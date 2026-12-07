<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->bigIncrements('product_id');
            $table->string('name');
            $table->boolean('is_active');
        });
        Schema::create('product_variants', function (Blueprint $table): void {
            $table->bigIncrements('variant_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('weight_grams', 10, 3);
        });
        Schema::create('retail_prices', function (Blueprint $table): void {
            $table->bigIncrements('retail_price_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('unit_price', 12, 2);
            $table->dateTime('effective_from');
        });

        $this->get('/')
            ->assertOk()
            ->assertSee('Something warm');
    }
}
