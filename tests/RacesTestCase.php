<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tests;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Processes at the same time, each with its own connection. They see only
 * what is committed, so there is no transaction to roll back: a test empties
 * the tables that were empty before it.
 */
abstract class RacesTestCase extends CustomersTestCase
{
    /** @var list<string> */
    private array $empty = [];

    protected function setUp(): void
    {
        if (! in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true) || ! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Needs MariaDB or MySQL, and pcntl.');
        }
        parent::setUp();
        $this->empty = array_values(array_filter(Schema::getTableListing(Schema::getCurrentSchemaListing(), false), fn (string $table): bool => ! DB::table($table)->exists()));
    }

    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        if ($this->app !== null) {
            Schema::withoutForeignKeyConstraints(function (): void {
                foreach ($this->empty as $table) {
                    DB::table($table)->delete();
                }
            });
        }
        parent::tearDown();
    }

    /**
     * Runs them all at once, each in a process that is killed at its end.
     *
     * @param  list<Closure(): mixed>  $runs
     * @return list<mixed> what each returned, or the class and message of its exception
     */
    protected function race(array $runs): array
    {
        DB::disconnect(); // A connection can't be shared with a child.
        $base = (string) tempnam(sys_get_temp_dir(), 'race-');
        $children = [];
        foreach ($runs as $i => $run) {
            $child = pcntl_fork();
            if ($child === 0) {
                while (! file_exists("{$base}.go")) {
                    usleep(500);
                }
                try {
                    $result = $run();
                } catch (Throwable $e) {
                    $result = $e::class.': '.$e->getMessage();
                }
                file_put_contents("{$base}.{$i}", json_encode($result));
                posix_kill(posix_getpid(), SIGKILL); // Not the shutdown of the test runner.
            }
            $children[] = $child;
        }
        touch("{$base}.go");
        foreach ($children as $child) {
            pcntl_waitpid($child, $status);
        }
        $results = array_map(fn (int $i): mixed => json_decode((string) @file_get_contents("{$base}.{$i}"), true), array_keys($runs));
        array_map(unlink(...), (array) glob("{$base}*"));

        return $results;
    }
}
