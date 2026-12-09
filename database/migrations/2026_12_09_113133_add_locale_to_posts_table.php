<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('locale', 2)->default('en')->after('post_category_id');
            // A translation points at the post it was translated from
            $table->foreignId('translation_of_id')->nullable()->after('locale')->constrained('posts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('translation_of_id');
            $table->dropColumn('locale');
        });
    }
};
