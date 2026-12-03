<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            if (! Schema::hasColumn('articles', 'cover_image')) {
                $table->string('cover_image')->nullable()->after('content');
            }
            if (! Schema::hasColumn('articles', 'location_label')) {
                $table->string('location_label', 120)->nullable()->after('cover_image');
            }
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            if (Schema::hasColumn('articles', 'location_label')) {
                $table->dropColumn('location_label');
            }
            if (Schema::hasColumn('articles', 'cover_image')) {
                $table->dropColumn('cover_image');
            }
        });
    }
};
