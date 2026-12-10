<?php

use App\Enums\Role;
use App\Models\Outlet;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Carbon::setTestNow('2026-12-10 06:00:00 UTC'); // 14:00 WITA
    $this->outlet = Outlet::factory()->create(['code' => 'DPS01', 'name' => 'Minimarket Sanur', 'timezone' => 'Asia/Makassar']);
    $this->ani = User::factory()->role(Role::Cashier, $this->outlet)->create(['name' => 'Ani']);
    $this->budi = User::factory()->role(Role::Cashier, $this->outlet)->create(['name' => 'Budi']);
    $this->shiftFor = fn (User $cashier, array $attributes = []): Shift => Shift::factory()->create([
        'outlet_id' => $cashier->outlet_id,
        'cashier_id' => $cashier->id,
        ...$attributes,
    ]);

    /** @param array<string, int> $payments metode => jumlah */
    $this->sale = function (Shift $shift, int $subtotal, array $payments, int $discount = 0, bool $voided = false, string $date = '2026-12-10'): Sale {
        $grand = $subtotal - $discount;
        $paid = array_sum($payments);
        $sale = Sale::query()->create([
            'receipt_no' => Str::random(20),
            'client_uuid' => (string) Str::uuid(),
            'outlet_id' => $shift->outlet_id,
            'shift_id' => $shift->id,
            'cashier_id' => $shift->cashier_id,
            'business_date' => $date,
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'grand_total' => $grand,
            'paid_total' => $paid,
            'change_amount' => $paid - $grand,
            'status' => 'completed',
        ]);
        foreach ($payments as $method => $amount) {
            $sale->payments()->create(['method' => $method, 'amount' => $amount, 'reference_no' => $method === 'cash' ? null : 'REF']);
        }
        if ($voided) {
            $sale->forceFill([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $shift->cashier_id,
                'void_approved_by' => $shift->cashier_id,
                'void_reason' => 'Salah input',
            ])->save();
        }

        return $sale;
    };
});

it('reports the daily outlet totals and keeps voids apart', function () {
    $shift = ($this->shiftFor)($this->ani);
    ($this->sale)($shift, 19500, ['cash' => 20000], voided: true);
    ($this->sale)($shift, 20000, ['cash' => 20000], discount: 2000);
    ($this->sale)($shift, 32000, ['qris' => 32000]);
    ($this->sale)($shift, 9000, ['cash' => 9000], date: '2026-12-09'); // hari lain
    ($this->sale)(($this->shiftFor)(User::factory()->role(Role::Cashier, Outlet::factory()->create())->create()), 7000, ['cash' => 7000]); // gerai lain

    actingAsRole(Role::Supervisor, $this->outlet);

    $this->getJson('/api/v1/reports/daily-outlet?date=2026-12-10')
        ->assertOk()
        ->assertJsonPath('message', 'Laporan harian gerai.')
        ->assertJsonPath('data.date', '2026-12-10')
        ->assertJsonPath('data.outlet.code', 'DPS01')
        ->assertJsonPath('data.sales_count', 2)
        ->assertJsonPath('data.gross_total', 52000)
        ->assertJsonPath('data.discount_total', 2000)
        ->assertJsonPath('data.net_total', 50000)
        ->assertJsonPath('data.average_per_sale', 25000)
        ->assertJsonPath('data.cash_net', 18000)
        ->assertJsonPath('data.qris_total', 32000)
        ->assertJsonPath('data.edc_total', 0)
        ->assertJsonPath('data.void_count', 1)
        ->assertJsonPath('data.void_total', 19500);
});

it('counts a split payment once and subtracts the change from cash', function () {
    ($this->sale)(($this->shiftFor)($this->ani), 30000, ['cash' => 15000, 'edc' => 20000]);
    actingAsRole(Role::StoreHead, $this->outlet);

    $this->getJson('/api/v1/reports/daily-outlet')
        ->assertOk()
        ->assertJsonPath('data.sales_count', 1)
        ->assertJsonPath('data.net_total', 30000)
        ->assertJsonPath('data.cash_net', 10000)
        ->assertJsonPath('data.edc_total', 20000);
});

it('returns zeros for a day without sales', function () {
    actingAsRole(Role::Supervisor, $this->outlet);

    $this->getJson('/api/v1/reports/daily-outlet?date=2026-01-01')
        ->assertOk()
        ->assertJsonPath('data.sales_count', 0)
        ->assertJsonPath('data.net_total', 0)
        ->assertJsonPath('data.average_per_sale', 0)
        ->assertJsonPath('data.void_count', 0);

    $this->getJson('/api/v1/reports/daily-cashier?date=2026-01-01')->assertOk()->assertJsonPath('data.cashiers', []);
});

it('uses today in the outlet timezone when no date is given', function () {
    Carbon::setTestNow('2026-12-09 17:00:00 UTC'); // 01:00 WITA tanggal 10
    actingAsRole(Role::Supervisor, $this->outlet);

    $this->getJson('/api/v1/reports/daily-outlet')->assertOk()->assertJsonPath('data.date', '2026-12-10');
});

it('reports each cashier with shifts and cash difference', function () {
    // Shift pertama Ani sudah ditutup (kurang 1.000), shift kedua masih buka.
    $closed = ($this->shiftFor)($this->ani, [
        'opened_at' => Carbon::parse('2026-12-09 23:00:00 UTC'), // 07:00 WITA tanggal 10
        'closed_at' => Carbon::parse('2026-12-10 04:00:00 UTC'),
        'expected_cash' => 118000,
        'counted_cash' => 117000,
        'status' => 'closed',
    ]);
    $open = ($this->shiftFor)($this->ani);
    ($this->sale)($closed, 18000, ['cash' => 20000]);
    ($this->sale)($open, 5000, ['qris' => 5000]);
    // Budi hanya membuka shift. Shift kemarin (23:00 WITA tanggal 9) tidak ikut.
    ($this->shiftFor)($this->budi, [
        'opened_at' => Carbon::parse('2026-12-09 15:00:00 UTC'),
        'closed_at' => Carbon::parse('2026-12-09 15:30:00 UTC'),
        'counted_cash' => 0,
        'status' => 'closed',
    ]);
    ($this->shiftFor)($this->budi);

    actingAsRole(Role::Supervisor, $this->outlet);

    $this->getJson('/api/v1/reports/daily-cashier?date=2026-12-10')
        ->assertOk()
        ->assertJsonPath('message', 'Laporan harian kasir.')
        ->assertJsonCount(2, 'data.cashiers')
        ->assertJsonPath('data.cashiers.0.cashier.name', 'Ani')
        ->assertJsonPath('data.cashiers.0.sales_count', 2)
        ->assertJsonPath('data.cashiers.0.net_total', 23000)
        ->assertJsonPath('data.cashiers.0.cash_net', 18000)
        ->assertJsonPath('data.cashiers.0.qris_total', 5000)
        ->assertJsonPath('data.cashiers.0.shift_count', 2)
        ->assertJsonPath('data.cashiers.0.open_shift_count', 1)
        ->assertJsonPath('data.cashiers.0.cash_difference', -1000)
        ->assertJsonPath('data.cashiers.1.cashier.name', 'Budi')
        ->assertJsonPath('data.cashiers.1.sales_count', 0)
        ->assertJsonPath('data.cashiers.1.shift_count', 1)
        ->assertJsonPath('data.cashiers.1.cash_difference', null);
});

it('forbids cashiers from reading reports', function () {
    Sanctum::actingAs($this->ani);

    $this->getJson('/api/v1/reports/daily-outlet')->assertForbidden();
    $this->getJson('/api/v1/reports/daily-cashier')->assertForbidden();
});

it('keeps store roles inside their own outlet', function () {
    actingAsRole(Role::StoreHead, Outlet::factory()->create());

    $this->getJson("/api/v1/reports/daily-outlet?outlet_id={$this->outlet->id}")->assertForbidden();
    $this->getJson("/api/v1/reports/daily-cashier?outlet_id={$this->outlet->id}")->assertForbidden();
});

it('requires an admin to choose an outlet', function () {
    actingAsRole(Role::Admin);

    $this->getJson('/api/v1/reports/daily-outlet')->assertUnprocessable()->assertJsonPath('error.errors.outlet_id.0', 'Gerai wajib dipilih.');
    $this->getJson("/api/v1/reports/daily-outlet?outlet_id={$this->outlet->id}")->assertOk();
});

it('rejects an invalid date or an unknown outlet', function () {
    actingAsRole(Role::Admin);

    $this->getJson("/api/v1/reports/daily-outlet?outlet_id={$this->outlet->id}&date=10-12-2026")->assertUnprocessable();
    $this->getJson('/api/v1/reports/daily-outlet?outlet_id=999999')->assertUnprocessable();
});

it('requires authentication', function () {
    $this->getJson('/api/v1/reports/daily-outlet')->assertUnauthorized();
});
