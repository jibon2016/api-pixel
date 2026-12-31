<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\JsonResponse;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Runs Artisan commands by URL, for shared hosting without a terminal.
 *
 * Only the commands listed here can run. Keep out anything that deletes data, such as migrate:fresh.
 */
class CommandController extends Controller
{
    private const MIGRATE = ['migrate' => ['--force' => true]];

    // The single commands are used because "optimize" and "optimize:clear" report success even if one fails.
    private const CLEAR = ['config:clear' => [], 'event:clear' => [], 'route:clear' => [], 'view:clear' => []];

    private const OPTIMIZE = ['config:cache' => [], 'event:cache' => [], 'route:cache' => [], 'view:cache' => []];

    private const COMMANDS = [
        'deploy' => self::CLEAR + self::MIGRATE + self::OPTIMIZE,
        'migrate' => self::MIGRATE,
        'migrate-status' => ['migrate:status' => []],
        'optimize' => self::OPTIMIZE,
        'optimize-clear' => self::CLEAR,
        'cache-clear' => ['cache:clear' => []],
        'queue-work' => ['queue:work' => ['--stop-when-empty' => true, '--max-time' => 20]],
        'queue-failed' => ['queue:failed' => []],
        'queue-retry' => ['queue:retry' => ['id' => ['all']]],
    ];

    /**
     * Stops at the first command that fails.
     */
    public function __invoke(Kernel $artisan, string $name): JsonResponse
    {
        if (! isset(self::COMMANDS[$name])) {
            return $this->respond(404, "Unknown command: {$name}", ['available' => array_keys(self::COMMANDS)]);
        }

        // Closing the browser must not stop a migration halfway. Some hosts disable these functions.
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
        if (function_exists('set_time_limit')) {
            set_time_limit(300);
        }

        $steps = [];

        foreach (self::COMMANDS[$name] as $command => $arguments) {
            // Passed in, because Artisan::output() is lost when config:cache boots a second app.
            $output = new BufferedOutput;
            $error = null;

            try {
                $success = $artisan->call($command, $arguments, $output) === 0;
            } catch (Throwable $e) {
                // An unwritable log must not hide the real error.
                rescue(fn () => report($e), report: false);
                $success = false;
                $error = $e->getMessage();
            }

            $steps[] = [
                'command' => $command,
                'success' => $success,
                'output' => array_values(array_filter(array_map(trim(...), explode("\n", $output->fetch())))),
                ...($error === null ? [] : ['error' => $error]),
            ];

            if (! $success) {
                return $this->respond(500, "{$name} failed at {$command}", ['steps' => $steps]);
            }
        }

        return $this->respond(200, "{$name} completed successfully", ['steps' => $steps]);
    }

    private function respond(int $status, string $message, array $data): JsonResponse
    {
        return new JsonResponse(
            ['success' => $status === 200, 'message' => $message, ...$data],
            $status,
            ['Cache-Control' => 'no-store'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
