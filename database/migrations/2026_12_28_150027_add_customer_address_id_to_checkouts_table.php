<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkouts', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_address_id')
                ->nullable()
                ->after('user_id')
                ->index();

            $table->foreign('customer_address_id')
                ->references('id')
                ->on('customer_addresses')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('checkouts', function (Blueprint $table) {
            $table->dropForeign(['customer_address_id']);
            $table->dropIndex(['customer_address_id']);
            $table->dropColumn('customer_address_id');
        });
    }
};