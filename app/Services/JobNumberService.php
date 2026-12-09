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
        return DB::transaction(function () {
            $row = DB::table('counters')->where('name', 'job_number')->lockForUpdate()->first();

            if (! $row) {
                try {
                    DB::table('counters')->insert([
                        'name' => 'job_number',
                        'value' => 0,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Another transaction inserted the counter row.
                }

                $row = DB::table('counters')->where('name', 'job_number')->lockForUpdate()->first();
            }

            if (! $row) {
                throw new ApiException('Internal server error', 500);
            }

            $next = (int) $row->value + 1;
            DB::table('counters')->where('name', 'job_number')->update(['value' => $next]);

            return sprintf('JOB-%d-%05d', (int) Carbon::now('UTC')->year, $next);
        });
    }
}
