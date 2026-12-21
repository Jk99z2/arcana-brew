<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cobros: money received, in cash or by transfer, by the partner who was logged in.
        // Never deleted: a mistaken one is annulled (anulado) with a reason.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete(); // null = counter sale
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();    // null = abono a la cuenta
            $table->decimal('amount', 10, 2);
            $table->string('method', 20);                  // efectivo | transferencia
            $table->string('reference', 120)->nullable();  // transfer reference
            $table->timestamp('paid_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'voided_at']);
            $table->index('paid_at');
        });

        // How each cobro is spread over orders. Derived: App\Support\Ledger rewrites a
        // customer's allocations whenever their orders or cobros change.
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();
            $table->index('order_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('paid', 10, 2)->default(0)->after('total'); // sum of its allocations
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('credit_limit', 10, 2)->nullable()->after('area'); // warns, doesn't block
            $table->decimal('balance', 10, 2)->default(0)->after('credit_limit'); // > 0 debe, < 0 a favor
            $table->timestamp('owing_since')->nullable()->after('balance');
            $table->index('balance');
        });

        // Orders delivered before cobros existed have no payments: they start as Pendiente.
        DB::statement("UPDATE customers SET balance = (SELECT COALESCE(SUM(orders.total), 0) FROM orders WHERE orders.customer_id = customers.id AND orders.status = 'entregado')");
        DB::statement("UPDATE customers SET owing_since = (SELECT MIN(orders.delivered_at) FROM orders WHERE orders.customer_id = customers.id AND orders.status = 'entregado' AND orders.total > 0)");
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['balance']);
            $table->dropColumn(['credit_limit', 'balance', 'owing_since']);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('paid');
        });
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
    }
};
