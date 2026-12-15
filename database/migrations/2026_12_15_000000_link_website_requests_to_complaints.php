<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->string('source')->default('app')->after('status');
        });

        Schema::table('service_requests', function (Blueprint $table) {
            $table->foreignId('complaint_id')
                ->nullable()
                ->after('request_number')
                ->constrained('complaints')
                ->nullOnDelete();
        });

        $rows = DB::table('service_requests')->whereNull('complaint_id')->orderBy('id')->get();

        foreach ($rows as $row) {
            $jobNumber = $this->complaintNumber($row->request_number);
            $completed = $row->status === 'completed';
            $message = is_string($row->message) ? trim($row->message) : '';
            $description = $message === '' ? (string) $row->service : $row->service."\n\n".$message;
            $now = now();

            $complaintId = DB::table('complaints')->insertGetId([
                'job_number' => $jobNumber,
                'customer_name' => $row->name,
                'customer_phone' => $row->phone,
                'customer_address' => $row->area,
                'description' => $description,
                'notes' => null,
                'units' => 1,
                'status' => $completed ? 'DONE' : 'NEW',
                'source' => 'website',
                'technician_id' => null,
                'created_by' => null,
                'completion_note' => null,
                'received_at' => $row->created_at ?: $now->format('Y-m-d H:i:s'),
                'assigned_at' => null,
                'started_at' => null,
                'completed_at' => $completed ? ($row->updated_at ?: $now) : null,
                'created_at' => $row->created_at ?: $now,
                'updated_at' => $row->updated_at ?: $now,
            ]);

            DB::table('job_history')->insert([
                'complaint_id' => $complaintId,
                'old_status' => null,
                'new_status' => $completed ? 'DONE' : 'NEW',
                'changed_by' => null,
                'note' => 'Complaint created from website request',
                'created_at' => $row->created_at ?: $now,
            ]);

            DB::table('service_requests')->where('id', $row->id)->update([
                'request_number' => $jobNumber,
                'complaint_id' => $complaintId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('complaint_id');
        });

        Schema::table('complaints', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }

    private function complaintNumber(mixed $requestNumber): string
    {
        $number = is_string($requestNumber) ? trim($requestNumber) : '';

        if ($number !== '' && ! DB::table('complaints')->where('job_number', $number)->exists()) {
            return $number;
        }

        $row = DB::table('counters')->where('name', 'job_number')->lockForUpdate()->first();
        $next = ((int) ($row->value ?? 0)) + 1;

        if ($row) {
            DB::table('counters')->where('name', 'job_number')->update(['value' => $next]);
        } else {
            DB::table('counters')->insert([
                'name' => 'job_number',
                'value' => $next,
            ]);
        }

        return sprintf('JOB-%d-%05d', (int) now()->utc()->year, $next);
    }
};
