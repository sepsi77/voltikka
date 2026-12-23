<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actor;
use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Documents\FieldValidator;
use Illuminate\Console\Command;
use JsonException;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * One CMS operation for agents: one JSON object on stdin, one JSON object on stdout, exit 0 or 1.
 * Its access level decides which declarations the request needs and what lets it store something.
 * See app/Services/Cms/AGENTS.md.
 */
abstract class CmsCommand extends Command
{
    public const READ = 'read';

    /** A private change: needs `actor` and `environment`, and stores something only with `--apply`. */
    public const WRITE = 'write';

    /** A change of the public site: also needs `authority: "publish"`, and the `impact_digest` in place of `--apply`. */
    public const PUBLISH = 'publish';

    public const ACCESS = self::READ;

    /** Bytes. A command that takes a file raises it. */
    protected const MAX_REQUEST_BYTES = 2 * 1024 * 1024;

    protected function configure(): void
    {
        if (static::ACCESS === self::WRITE) {
            $this->addOption('apply', null, InputOption::VALUE_NONE, 'Store the result; without it the command only shows what it would do');
        }
    }

    /** @return array<string, Field> the fields of this operation, without the declarations */
    abstract protected function fields(): array;

    /**
     * @param  array<string, mixed>  $request  valid against requestFields()
     * @return array<string, mixed> the `data` of the result
     */
    abstract protected function perform(array $request): array;

    /** @return array<string, Field> */
    final public function requestFields(): array
    {
        $fields = $this->fields();
        if (static::ACCESS !== self::READ) {
            $fields['actor'] = Field::object([
                'name' => Field::text(120),
                'session' => Field::text(200),
                'assignment' => Field::text(500),
            ])->note('Who writes, from which session, and the task or message that asked for it.');
            $fields['environment'] = Field::text(40)
                ->note('The environment that you mean to change. Must be equal to the environment of this application.');
        }
        if (static::ACCESS === self::PUBLISH) {
            $fields['authority'] = Field::enum(['publish'])
                ->note('Send it only when your assignment authorizes this change of the public site.');
        }

        return $fields;
    }

    final public function handle(): int
    {
        try {
            $request = $this->request();
            $result = ['ok' => true] + match (true) {
                static::ACCESS === self::READ => ['data' => $this->perform($request)],
                static::ACCESS === self::PUBLISH || $this->option('apply') => ['applied' => true, 'data' => $this->perform($request)],
                // Not "data": its ids and versions do not exist.
                default => [
                    'applied' => false,
                    'message' => 'Dry run: nothing was stored. Send the same request with --apply to store it.',
                    'would_return' => app(ContentWriter::class)->dryRun(fn () => $this->perform($request)),
                ],
            };
            $json = $this->encode($result);
        } catch (Throwable $exception) {
            if (! $exception instanceof CmsException) {
                report($exception);
                // The message can hold document text or connection facts; the class cannot.
                $exception = new CmsException(CmsError::InternalError, 'Unexpected '.class_basename($exception).'. See the application log.');
            }
            $json = $this->encode(['ok' => false, 'error' => [
                'code' => $exception->error->value,
                'message' => $exception->getMessage(),
                'fields' => (object) $exception->fields,
                'details' => (object) $exception->details,
            ]]);
        }

        // Raw: the console would read <…> in a document as a style tag.
        $this->output->writeln($json, OutputInterface::OUTPUT_RAW);

        return isset($result) ? self::SUCCESS : self::FAILURE;
    }

    /** @param  array<string, mixed>  $request */
    final protected function actor(array $request): Actor
    {
        return Actor::agent(...$request['actor']);
    }

    /** @return array<string, mixed> */
    private function request(): array
    {
        [$request, $errors] = app(FieldValidator::class)->validate($this->requestFields(), $this->readRequest());
        // It has an error code of its own, after the other checks.
        $unauthorized = static::ACCESS === self::PUBLISH && isset($errors['authority']);
        if ($unauthorized) {
            unset($errors['authority']);
        }
        if ($errors !== []) {
            throw CmsException::invalid($errors, 'The request is not valid.');
        }
        if (static::ACCESS !== self::READ && $request['environment'] !== app()->environment()) {
            throw new CmsException(CmsError::EnvironmentMismatch, 'This application runs in "'.app()->environment()."\", not in \"{$request['environment']}\".");
        }
        if ($unauthorized) {
            throw new CmsException(CmsError::AuthorityRequired, 'This changes the public site. Send authority "publish" only when your assignment authorizes it.');
        }

        return $request;
    }

    /** @return array<string, mixed> */
    protected function readRequest(): array
    {
        return $this->decodeRequest($this->stdin(static::MAX_REQUEST_BYTES));
    }

    final protected function stdin(int $maxBytes): string
    {
        $stream = $this->input instanceof StreamableInputInterface ? $this->input->getStream() : null;
        // Without a pipe there is no request; do not wait for a person to type one.
        if ($stream === null && stream_isatty(STDIN)) {
            return '';
        }
        $content = (string) stream_get_contents($stream ?? STDIN, $maxBytes + 1);
        if (strlen($content) > $maxBytes) {
            throw new CmsException(CmsError::InvalidRequest, "The input is larger than {$maxBytes} bytes.");
        }

        return $content;
    }

    /** @return array<string, mixed> */
    final protected function decodeRequest(string $json): array
    {
        // Without trim(), which copies a request that can be 28 MB.
        $start = $json[strspn($json, " \t\r\n")] ?? null;
        if ($start === null) {
            return [];
        }
        if ($start !== '{') {
            throw new CmsException(CmsError::InvalidRequest, 'The request must be one JSON object.');
        }
        try {
            return json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new CmsException(CmsError::InvalidRequest, 'The request is not valid JSON: '.$exception->getMessage().'.');
        }
    }

    /** @param  array<string, mixed>  $result */
    private function encode(array $result): string
    {
        return json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
