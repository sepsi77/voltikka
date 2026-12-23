<?php

namespace Tests\Concerns;

use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** Runs CMS commands as an agent does: JSON on stdin, JSON from stdout, and the exit code. */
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
        $input = new ArrayInput(['command' => $command, ...$options]);
        $input->setStream($stream);
        $output = new BufferedOutput;
        $exit = $this->app->make(Kernel::class)->handle($input, $output);

        return [$exit, json_decode($output->fetch(), true, flags: JSON_THROW_ON_ERROR)];
    }
}
