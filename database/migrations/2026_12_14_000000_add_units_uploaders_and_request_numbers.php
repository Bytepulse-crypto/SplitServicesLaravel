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
            $table->unsignedInteger('units')->default(1)->after('notes');
        });

        Schema::table('job_photos', function (Blueprint $table) {
            $table->foreignId('uploaded_by')->nullable()->after('technician_id')->constrained('users')->nullOnDelete();
        });

        DB::table('job_photos')->whereNull('uploaded_by')->update([
            'uploaded_by' => DB::raw('technician_id'),
        ]);

        Schema::table('service_requests', function (Blueprint $table) {
            $table->string('request_number')->nullable()->unique()->after('id');
        });

        if (! DB::table('counters')->where('name', 'request_number')->exists()) {
            DB::table('counters')->insert([
                'name' => 'request_number',
                'value' => 0,
            ]);
        }

        $year = (int) now()->utc()->year;
        $rows = DB::table('service_requests')->whereNull('request_number')->orderBy('id')->get(['id']);
        foreach ($rows as $row) {
            $value = (int) DB::table('counters')->where('name', 'request_number')->value('value') + 1;
            DB::table('counters')->where('name', 'request_number')->update(['value' => $value]);
            DB::table('service_requests')->where('id', $row->id)->update([
                'request_number' => sprintf('SR-%d-%05d', $year, $value),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('job_photos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('uploaded_by');
        });

        Schema::table('complaints', function (Blueprint $table) {
            $table->dropColumn('units');
        });

        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropUnique(['request_number']);
            $table->dropColumn('request_number');
        });

        DB::table('counters')->where('name', 'request_number')->delete();
    }
};
