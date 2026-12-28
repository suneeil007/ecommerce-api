
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Transactions are required for safe order creation and stock deduction.
        DB::statement('ALTER TABLE orders ENGINE=InnoDB');
        DB::statement('ALTER TABLE checkout_items ENGINE=InnoDB');
        DB::statement('ALTER TABLE order_items ENGINE=InnoDB');

        // Link each order to the checkout that created it.
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('checkout_id')
                ->nullable()
                ->after('cart_id')
                ->unique()
                ->constrained('checkouts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['checkout_id']);
            $table->dropUnique(['checkout_id']);
            $table->dropColumn('checkout_id');
        });

        // Keep the tables as InnoDB when rolling back.
    }
};
