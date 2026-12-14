<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('seo_pro_errors', function (Blueprint $table) {
            $table->dropIndex(['site', 'url']);
        });

        Schema::table('seo_pro_errors', function (Blueprint $table) {
            $table->text('url')->change();
            $table->char('url_hash', 32)->nullable()->after('url');
        });

        DB::table('seo_pro_errors')->lazyById()->each(function (object $error) {
            DB::table('seo_pro_errors')
                ->where('id', $error->id)
                ->update(['url_hash' => md5($error->url)]);
        });

        Schema::table('seo_pro_errors', function (Blueprint $table) {
            $table->char('url_hash', 32)->nullable(false)->change();
            $table->index(['site', 'url_hash']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('seo_pro_errors', function (Blueprint $table) {
            $table->dropIndex(['site', 'url_hash']);
            $table->dropColumn('url_hash');
        });

        Schema::table('seo_pro_errors', function (Blueprint $table) {
            $table->string('url')->change();
            $table->index(['site', 'url']);
        });
    }
};
