<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('investments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120); // Ex: Tesouro Selic 2029, MXRF11, CDB Inter, Bitcoin
            $table->string('asset_type', 60); // Ex: Renda Fixa, Ações, FIIs, Cripto, ETF, Previdência
            $table->string('institution', 100)->nullable(); // Ex: NuInvest, Rico, Inter, XP
            $table->unsignedBigInteger('amount_cents'); // Valor do aporte em centavos
            $table->date('date'); // Data do aporte
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'date']);
            $table->index(['user_id', 'asset_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('investments');
    }
};
