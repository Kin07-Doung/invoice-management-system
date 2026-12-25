<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Code corrections accepted for an upload (e.g. an unknown customer code replaced by the right one).
     * They are applied when the file is checked again, so the original Excel file stays untouched.
     */
    public function up(): void
    {
        Schema::table('upload_batches', function (Blueprint $table) {
            $table->json('code_fixes')->nullable()->after('column_matches');
        });
    }

    public function down(): void
    {
        Schema::table('upload_batches', function (Blueprint $table) {
            $table->dropColumn('code_fixes');
        });
    }
};
