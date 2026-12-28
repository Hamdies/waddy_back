<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What an open store dashboard shows as it happens: a cancelled order, a rider arriving, an answer of Waddy. Rows go after two days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_news', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('kind', 20);
            $table->json('words'); // en and ar: title, text
            $table->unsignedBigInteger('about_id')->nullable(); // the order, conversation or product
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['store_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_news');
    }
};
