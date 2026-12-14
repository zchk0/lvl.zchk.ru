<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->unsignedTinyInteger('public_title_size')->nullable();
            $table->unsignedTinyInteger('public_description_size')->nullable();
            $table->unsignedTinyInteger('public_title_size_mobile')->nullable();
            $table->unsignedTinyInteger('public_description_size_mobile')->nullable();
            $table->unsignedTinyInteger('public_title_size_tablet')->nullable();
            $table->unsignedTinyInteger('public_description_size_tablet')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('boards', function (Blueprint $table) {
            $table->dropColumn([
                'public_title_size', 'public_description_size',
                'public_title_size_mobile', 'public_description_size_mobile',
                'public_title_size_tablet', 'public_description_size_tablet',
            ]);
        });
    }
};
