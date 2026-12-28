<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE customer_addresses ENGINE=InnoDB');
        DB::statement('ALTER TABLE provinces ENGINE=InnoDB');
        DB::statement('ALTER TABLE districts ENGINE=InnoDB');
    }

    public function down(): void
    {
        // Keep InnoDB. Reverting to MyISAM would remove transaction support.
    }
};