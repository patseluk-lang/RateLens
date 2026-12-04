<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->date('rate_date');
            $table->decimal('rate', 24, 12);
            $table->string('provider', 32)->default('frankfurter');
            $table->timestampsTz();

            $table->foreign('base_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->foreign('quote_currency')->references('code')->on('currencies')->restrictOnDelete();
            $table->unique(['base_currency', 'quote_currency', 'rate_date', 'provider'], 'exchange_rates_pair_date_provider_unique');
            $table->index(['base_currency', 'quote_currency', 'rate_date'], 'exchange_rates_pair_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
