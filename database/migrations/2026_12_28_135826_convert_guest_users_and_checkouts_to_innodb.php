
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE guest_users ENGINE=InnoDB');
        DB::statement('ALTER TABLE checkouts ENGINE=InnoDB');

        Schema::table('checkouts', function (Blueprint $table) {
            $table->foreign('guest_user_id')
                ->references('id')
                ->on('guest_users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('checkouts', function (Blueprint $table) {
            $table->dropForeign(['guest_user_id']);
        });

        // Keep both tables using InnoDB.
        // Do not downgrade to MyISAM.
    }
};
