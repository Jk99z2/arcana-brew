<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tarjeta de lealtad (1.15.0): customers sign up at /tarjeta, earn a sello per delivered
 * order, and get a free coffee at 10 and a birthday coupon. App\Support\Loyalty writes
 * stamps, rewards and loyalty_log; nothing else does.
 */
return new class extends Migration
{
    /** sha256 of the Aviso de privacidad shipped until 1.14.0 (trimmed, \n line ends) */
    private const OLD_PRIVACY_TEXT = 'c86b5943b488a940e27d2063551de2293a9346a14160a23cc7a14031882b08bf';

    private const OLD_LEGAL_NAME = 'Ochoa Real Estate Services';

    public function up(): void
    {
        // Phones become the login: one customer per phone, stored as 10 digits.
        // Two customers with the same number stop the update so nothing is merged by mistake.
        $phones = [];
        foreach (DB::table('customers')->whereNotNull('phone')->orderBy('id')->get(['id', 'name', 'phone']) as $row) {
            $phone = Customer::normalizePhone($row->phone);
            if ($phone !== null && isset($phones[$phone])) {
                throw new RuntimeException(sprintf(
                    'Dos clientes tienen el teléfono %s: «%s» (#%d) y «%s» (#%d). Corrige uno en Clientes y vuelve a actualizar.',
                    $phone, $phones[$phone]['name'], $phones[$phone]['id'], $row->name, $row->id,
                ));
            }
            if ($phone !== null) {
                $phones[$phone] = ['id' => $row->id, 'name' => $row->name];
            }
            if ($phone !== $row->phone) {
                DB::table('customers')->where('id', $row->id)->update(['phone' => $phone]);
            }
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->unique('phone');
            $table->unsignedTinyInteger('birth_day')->nullable()->after('phone');
            $table->unsignedTinyInteger('birth_month')->nullable()->after('birth_day');
            // What the customer's QR holds: random, never the phone or the id. Never changes,
            // so a Google Wallet or Apple Wallet pass can carry it later.
            $table->string('qr_token', 64)->nullable()->unique()->after('birth_month');
            $table->string('pin')->nullable()->after('qr_token');          // NIP, hashed
            $table->rememberToken();
            $table->timestamp('registered_at')->nullable()->after('pin');  // signed up at /tarjeta
        });

        foreach (DB::table('customers')->whereNull('qr_token')->pluck('id') as $id) {
            DB::table('customers')->where('id', $id)->update(['qr_token' => Customer::newQrToken()]);
        }

        // Sellos. One row per sello; progress is always counted from these rows.
        // unique(order_id, seq): an order can never be stamped twice (seq > 1 only in «por bebida»).
        // Never deleted: undone with voided_at, voided_by and a reason.
        Schema::create('stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('seq')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'seq']);
            $table->index(['customer_id', 'voided_at']);
        });

        // Cupones. period = card number (free_coffee) or year (birthday):
        // unique(customer_id, type, period) = one coupon per full card and one birthday a year.
        // order_item_id = the free line it was redeemed on; unique, so a coupon is used once.
        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                    // free_coffee | birthday
            $table->unsignedInteger('period');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->foreignId('redeemed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();    // a sello of its card was undone
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['customer_id', 'type', 'period']);
            $table->index(['customer_id', 'redeemed_at']);
        });

        // Who undid a sello or a canje, reset a NIP or changed a birthday, and when.
        Schema::create('loyalty_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->foreignId('stamp_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reward_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('details', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['customer_id', 'created_at']);
        });

        // Aviso de privacidad now names Arcana Brew and covers the tarjeta. Settings saved in
        // Sitio keep the old text: replace it only where it is still the old default, unedited.
        $stored = DB::table('settings')->whereIn('key', ['privacy_text', 'legal_name'])->pluck('value', 'key');
        $text = isset($stored['privacy_text']) ? json_decode($stored['privacy_text'], true) : null;
        if (is_string($text) && hash('sha256', trim(str_replace("\r\n", "\n", $text))) === self::OLD_PRIVACY_TEXT) {
            DB::table('settings')->where('key', 'privacy_text')->update([
                'value' => json_encode(file_get_contents(resource_path('legal/aviso-de-privacidad.md')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);
        }
        if (isset($stored['legal_name']) && json_decode($stored['legal_name'], true) === self::OLD_LEGAL_NAME) {
            DB::table('settings')->where('key', 'legal_name')->update([
                'value' => json_encode('Arcana Brew'),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_log');
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('stamps');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropUnique(['qr_token']);
            $table->dropColumn(['birth_day', 'birth_month', 'qr_token', 'pin', 'remember_token', 'registered_at']);
        });
    }
};
