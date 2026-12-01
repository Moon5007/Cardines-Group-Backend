<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('option1_name');   // e.g. "Color"
            $table->string('option1_value');  // e.g. "Black"
            $table->string('option2_name')->nullable();  // e.g. "Size"
            $table->string('option2_value')->nullable(); // e.g. "M"
            $table->string('sku')->nullable();
            $table->decimal('price', 10, 2)->nullable(); // null = use the product's price
            $table->integer('stock')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
