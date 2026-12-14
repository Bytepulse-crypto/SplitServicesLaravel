<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class JobNumberService
{
    public function next(): string
    {
        return $this->nextFormatted('job_number', 'JOB-%d-%05d');
    }

    public function nextRequest(): string
    {
        return $this->nextFormatted('request_number', 'SR-%d-%05d');
    }

    private function nextFormatted(string $counter, string $format): string
    {
        return DB::transaction(function () use ($counter, $format) {
            $row = DB::table('counters')->where('name', $counter)->lockForUpdate()->first();

            if (! $row) {
                try {
                    DB::table('counters')->insert([
                        'name' => $counter,
                        'value' => 0,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Another transaction inserted the counter row.
                }

                $row = DB::table('counters')->where('name', $counter)->lockForUpdate()->first();
            }

            if (! $row) {
                throw new ApiException('Internal server error', 500);
            }

            $next = (int) $row->value + 1;
            DB::table('counters')->where('name', $counter)->update(['value' => $next]);

            return sprintf($format, (int) Carbon::now('UTC')->year, $next);
        });
    }
}
