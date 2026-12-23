<?php

namespace Tests\Feature\Cms;

use App\Models\Cms\CmsRevision;
use App\Models\User;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Sentry\Event;
use Sentry\Laravel\ServiceProvider;
use Sentry\Options;
use Sentry\SentrySdk;
use Sentry\Serializer\PayloadSerializer;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** The text of a draft stays out of laravel.log, Sentry Issues and Sentry Logs when its write fails. */
class CmsErrorReportPrivacyTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    /** Short, because PHP cuts a text argument of a stack trace to 15 characters. */
    private const SECRET = 'KETTUSALAISUUS';

    /** @var list<Event> */
    private array $events = [];

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();
        // The PHP of the tests is not the PHP of the image.
        $image = parse_ini_file(base_path('../php-uploads.ini'));
        $previousIni = ini_set('zend.exception_ignore_args', $image['zend.exception_ignore_args'] ?? '0');
        $this->logFile = tempnam(sys_get_temp_dir(), 'voltikka-log-');
        $previousHub = SentrySdk::getCurrentHub();
        $this->beforeApplicationDestroyed(function () use ($previousIni, $previousHub) {
            ini_set('zend.exception_ignore_args', $previousIni);
            SentrySdk::setCurrentHub($previousHub);
            unlink($this->logFile);
        });
        $this->startProductionReporting();
    }

    public function test_a_failed_save_of_a_command_reports_no_text_of_the_draft(): void
    {
        $this->failRevisionInserts();
        // The command line of an upload, as the shell gives it: the breadcrumb would keep it.
        $line = ['artisan', 'cms:media-upload', '--stdin-binary', '--request={"title":"'.self::SECRET.'"}'];
        event(new CommandStarting('cms:media-upload', new ArgvInput($line), new NullOutput));

        $error = $this->cmsError('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->secretArticle()], self::SECRET));

        $this->assertSame('internal_error', $error['code']);
        $this->assertReportedWithoutText(json_encode($error));
    }

    public function test_a_failed_save_in_the_panel_reports_no_text_of_the_draft(): void
    {
        $this->actingAs(User::factory()->create()->forceFill(['is_admin' => true]));
        $id = $this->create('article', $this->secretArticle());
        $html = $this->get("/admin/cms-contents/{$id}/edit")->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $snapshots = array_map(fn (string $snapshot) => html_entity_decode($snapshot, ENT_QUOTES), $matches[1]);
        $page = array_values(array_filter($snapshots, fn (string $snapshot) => isset(json_decode($snapshot, true)['data']['contentId'])))[0];
        $this->failRevisionInserts();
        config(['app.debug' => false]);

        $body = json_encode(['components' => [[
            'snapshot' => $page,
            'updates' => ['data.lead' => self::SECRET.' toinen'],
            'calls' => [['method' => 'save', 'params' => []]],
        ]]]);
        $response = $this->call('POST', app('livewire')->getUpdateUri(), server: [
            'CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => strlen($body), 'HTTP_X_LIVEWIRE' => '1',
        ], content: $body);

        $response->assertStatus(500);
        $this->assertReportedWithoutText($response->getContent());
    }

    /** @return array<string, mixed> */
    private function secretArticle(): array
    {
        return $this->article([
            'title' => self::SECRET,
            'lead' => self::SECRET.' lead',
            'blocks' => [['id' => 'intro', 'type' => 'prose', 'markdown' => self::SECRET.' markdown']],
        ]);
    }

    private function failRevisionInserts(): void
    {
        CmsRevision::creating(function (CmsRevision $revision): void {
            $revision->content_id = 'missing'; // the foreign key refuses the row
        });
    }

    private function assertReportedWithoutText(string $answer): void
    {
        app()->terminate();
        $serializer = new PayloadSerializer(new Options(['dsn' => 'https://public@example.com/1']));
        $payloads = array_map($serializer->serialize(...), $this->events);
        $types = array_map(fn (Event $event) => (string) $event->getType(), $this->events);
        $log = file_get_contents($this->logFile);

        // The failure itself is reported, once in each place.
        $this->assertEqualsCanonicalizing(['event', 'log'], $types);
        foreach ([...$payloads, $log] as $report) {
            $this->assertStringContainsString('SQLSTATE[23000]', $report);
            $this->assertStringContainsString('insert into', $report);
        }
        foreach ([...array_combine($types, $payloads), 'laravel.log' => $log, 'answer' => $answer] as $place => $report) {
            $position = strpos($report, self::SECRET);
            $this->assertFalse($position, "{$place}: ".substr($report, max(0, (int) $position - 200), 260));
        }
    }

    /** config/deploy.yml: LOG_STACK=single,sentry_logs and SENTRY_ENABLE_LOGS=true. Nothing goes to the network. */
    private function startProductionReporting(): void
    {
        config([
            'logging.channels.stack.channels' => ['single', 'sentry_logs'],
            'logging.channels.single.path' => $this->logFile,
            'sentry.dsn' => 'https://public@example.com/1',
            'sentry.enable_logs' => true,
            'sentry.transport' => new class($this->events) implements TransportInterface
            {
                /** @param  list<Event>  $events */
                public function __construct(private array &$events) {}

                public function send(Event $event): Result
                {
                    $this->events[] = $event;

                    return new Result(ResultStatus::success(), $event);
                }

                public function close(?int $timeout = null): Result
                {
                    return new Result(ResultStatus::success());
                }
            },
        ]);
        Log::forgetChannel('stack');
        Log::forgetChannel('single');
        $this->app->register(ServiceProvider::class, force: true);
    }
}
