<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// All money is stored as whole nanodollars (1 USD = 1,000,000,000) in bigint columns. Pixelforge prices are exact to
// nine decimal places, so integers hold every amount exactly and sums never drift the way floats do.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->bigInteger('balance_nano')->default(0);
            $t->boolean('is_admin')->default(false);
        });

        Schema::create('generations', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();                     // our id: the Idempotency-Key and metadata.generation_id
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('pixelforge_id')->nullable()->unique(); // gen_…, known once Pixelforge accepts it
            $t->string('status', 16)->index();              // pending (ours) → queued → processing → succeeded | failed
            $t->text('prompt');
            $t->string('size', 16);
            $t->string('quality', 8);
            $t->json('reference_images');
            $t->bigInteger('estimate_nano');                // likely price shown to the user before submitting
            $t->bigInteger('estimate_max_nano');            // the most it can cost: what's held from the balance
            $t->json('rates')->nullable();                  // Pixelforge's rates for this generation (fixed at creation)
            $t->json('usage')->nullable();                  // token usage, once succeeded
            $t->bigInteger('provider_cost_nano')->nullable(); // what Pixelforge charged us
            $t->bigInteger('charge_nano')->nullable();      // what the user paid (provider cost + markup); 0 if failed
            $t->string('error_code', 64)->nullable();
            $t->string('error_message', 500)->nullable();
            $t->text('image_url')->nullable();
            $t->timestamp('image_url_expires_at')->nullable();
            $t->unsignedSmallInteger('submit_attempts')->default(0);
            $t->timestamp('submitted_at')->nullable();      // when Pixelforge accepted it
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable()->index(); // Pixelforge bills on the UTC day it completed
            $t->timestamps();
        });

        // Every Pixelforge event we accepted. The unique event id is what makes a redelivered event a no-op.
        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->string('event_id')->unique();
            $t->string('type', 64);
            $t->string('pixelforge_id')->nullable()->index();
            $t->unsignedSmallInteger('delivery_attempt')->default(1);
            $t->json('payload');
            $t->timestamp('created_at')->nullable();
        });

        // The credit ledger: every change to a balance is a row. users.balance_nano is the running total, updated in the
        // same transaction. A generation can have at most one row of each kind, so it can never be charged twice.
        Schema::create('credit_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 16);      // grant | purchase | hold | release | charge
            $t->bigInteger('amount_nano'); // signed: + adds credit, - takes it
            $t->string('note')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['generation_id', 'kind']);
            $t->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('generations');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['balance_nano', 'is_admin']));
    }
};
