
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guest_users', function (Blueprint $table) {
            $table->unsignedBigInteger('province_id')
                ->nullable()
                ->after('email_verified_at')
                ->index();

            $table->string('province', 100)
                ->nullable();

            $table->unsignedBigInteger('district_id')
                ->nullable()
                ->index();

            $table->string('district', 100)
                ->nullable();

            $table->string('city', 150)->nullable();

            $table->text('address')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guest_users', function (Blueprint $table) {
            $table->dropIndex(['province_id']);
            $table->dropIndex(['district_id']);

            $table->dropColumn([
                'province_id',
                'province',
                'district_id',
                'district',
                'city',
                'address',
            ]);
        });
    }
};
