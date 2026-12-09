<?php

namespace App\Jobs;

use App\Domain\Students\StudentImport;
use App\Models\ImportJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Analyse asynchrone d'un import (F-ETU-01) : tentatives bornées, reprise idempotente. */
class AnalyseStudentImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public readonly int $jobId) {}

    public function handle(): void
    {
        $job = ImportJob::query()->find($this->jobId);
        if ($job !== null && $job->status === StudentImport::QUEUED) {
            StudentImport::analyse($job);
        }
    }

    public function failed(\Throwable $e): void
    {
        ImportJob::query()->whereKey($this->jobId)->update(['status' => StudentImport::FAILED]);
    }
}
