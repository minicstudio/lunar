<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lunar\Base\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table($this->prefix.'collections', function (Blueprint $table) {
            $table->boolean('created_by_ai')->default(false)->after('attribute_data');
        });
    }

    public function down(): void
    {
        Schema::table($this->prefix.'collections', function (Blueprint $table) {
            $table->dropColumn('created_by_ai');
        });
    }
};
