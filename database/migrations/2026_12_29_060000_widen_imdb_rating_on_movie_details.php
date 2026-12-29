<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * decimal(2, 1) stops at 9.9, so MySQL refused every title rated 10.0.
     */
    public function up(): void
    {
        Schema::table('movie_details', function (Blueprint $table): void {
            $table->decimal('imdb_rating', 3, 1)->change();
        });
    }

    /**
     * A 10.0 does not fit the old column, so it is lowered to 9.9 first; the next OMDb refresh cannot restore it.
     */
    public function down(): void
    {
        DB::table('movie_details')->where('imdb_rating', '>', 9.9)->update(['imdb_rating' => 9.9]);

        Schema::table('movie_details', function (Blueprint $table): void {
            $table->decimal('imdb_rating', 2, 1)->change();
        });
    }
};
