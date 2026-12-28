<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE order_sequences ENGINE=InnoDB');
    }

    public function down(): void
    {
        // Keep InnoDB for transactional safety.
    }
};