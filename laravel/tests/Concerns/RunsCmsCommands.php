<?php

namespace Tests\Concerns;

use App\Console\Commands\Cms\CmsCommand;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Runs CMS commands as an agent does: JSON on stdin, JSON from stdout, and the exit code. A private
 * write gets --apply; give the option --apply => false for its dry run.
 */
trait RunsCmsCommands
{
    /**
     * @param  array<string, mixed>|string  $request
     * @param  array<string, mixed>  $options  command options, such as --request
     * @return array<string, mixed> the `data` of a successful result
     */
    protected function cms(string $command, array|string $request = [], array $options = []): array
    {
        [$exit, $result] = $this->runCms($command, $request, $options);
        $this->assertSame([0, true], [$exit, $result['ok']], json_encode($result, JSON_UNESCAPED_UNICODE));

        return $result['data'];
    }

    /**
     * @param  array<string, mixed>|string  $request
     * @param  array<string, mixed>  $options  command options, such as --request
     * @return array<string, mixed> the `error` of a failed result
     */
    protected function cmsError(string $command, array|string $request = [], array $options = []): array
    {
        [$exit, $result] = $this->runCms($command, $request, $options);
        $this->assertSame([1, false], [$exit, $result['ok']], json_encode($result, JSON_UNESCAPED_UNICODE));

        return $result['error'];
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed> the request with the declarations of a write
     */
    protected function asAgent(array $request, string $name = 'Claude'): array
    {
        return $request + [
            'environment' => 'testing',
            'actor' => ['name' => $name, 'session' => 'session-1', 'assignment' => 'VOL-62'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function article(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Lämmitys talvella',
            'lead' => 'Miten lämmität halvalla.',
            'slug' => 'lammitys-talvella',
            'seo_title' => 'Lämmitys talvella',
            'seo_description' => 'Lämmitysopas.',
            'blocks' => [
                ['id' => 'intro', 'type' => 'prose', 'markdown' => 'Ensimmäinen kappale.'],
                ['id' => 'tip', 'type' => 'callout', 'style' => 'advice', 'title' => 'Vertaa ensin.'],
            ],
        ];
    }

    /** @param  array<string, mixed>  $document */
    protected function create(string $type, array $document): string
    {
        return $this->cms('cms:save', $this->asAgent(['type' => $type, 'document' => $document]))['id'];
    }

    /** @param  array<string, mixed>  $changes */
    protected function save(string $id, array $changes): void
    {
        $shown = $this->cms('cms:show', ['id' => $id]);
        $this->cms('cms:save', $this->asAgent([
            'id' => $id, 'expected_version' => $shown['version'], 'document' => $changes + $shown['document'],
        ]));
    }

    protected function version(string $id): int
    {
        return $this->cms('cms:show', ['id' => $id])['version'];
    }

    /** @return array<string, mixed> the request of an agent that read the impact just now */
    protected function publishRequest(string $id, string $operation = 'publish'): array
    {
        return $this->asAgent([
            'id' => $id,
            'expected_version' => $this->version($id),
            'impact_digest' => $this->cms('cms:impact', ['id' => $id, 'operation' => $operation])['digest'],
            'authority' => 'publish',
        ]);
    }

    /** @return array<string, mixed> */
    protected function publish(string $id): array
    {
        return $this->cms('cms:publish', $this->publishRequest($id));
    }

    /**
     * @param  array<string, mixed>|string  $request
     * @param  array<string, mixed>  $options
     * @return array{int, array<string, mixed>}
     */
    private function runCms(string $command, array|string $request, array $options = []): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, is_string($request) ? $request : json_encode((object) $request));
        rewind($stream);
        $kernel = $this->app->make(Kernel::class);
        $known = $kernel->all()[$command] ?? null;
        if ($known instanceof CmsCommand && $known::ACCESS === CmsCommand::WRITE) {
            $options += ['--apply' => true];
        }
        $input = new ArrayInput(['command' => $command, ...$options]);
        $input->setStream($stream);
        $output = new BufferedOutput;
        $exit = $kernel->handle($input, $output);

        return [$exit, json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR)];
    }
}
