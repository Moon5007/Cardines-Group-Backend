<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // create_carts_table already defines user_id, so only add it if it's missing
        if (Schema::hasColumn('carts', 'user_id')) {
            return;
        }

        Schema::table('carts', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // user_id belongs to the create_carts_table migration, so there is nothing to undo here
    }
};