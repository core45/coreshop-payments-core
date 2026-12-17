<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Core45\Payments\Actions\MarkOrderAsPaid;
use Core45\Payments\Actions\ReleaseOrderStock;
use Core45\Payments\Support\FulfilmentLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;

/**
 * Which order lines MarkOrderAsPaid and ReleaseOrderStock move stock for.
 *
 * Host-run, like the rest of this package's tests (see tests/README.md): copy into the
 * host's tests/Feature/Payments, next to PaymentCallbackTestCase.
 *
 * Two branches. A host whose Order defines itemsRequiringPhysicalFulfilment() (a shop with
 * gift vouchers) decides the lines itself; every other host keeps the package's original
 * rule, every normal product line. The host-relation tests skip in a shop without gifts.
 */
final class FulfilmentLinesTest extends PaymentCallbackTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('system-settings.stock-reservation-timeout', 15);
    }

    public function test_without_the_host_relation_every_normal_product_line_takes_stock(): void
    {
        $product = $this->makeProduct(stockQty: 100);
        $order = $this->makeUnpaidOrder($product, quantity: 2);
        $this->addLine($order, $product, quantity: 3, attributes: ['is_virtual' => true]);
        $this->addLine($order, $product, quantity: 7, attributes: ['is_reward' => true]);

        $legacyOrder = $this->orderWithoutHostRelation($order);

        $this->assertFalse(method_exists($legacyOrder, 'itemsRequiringPhysicalFulfilment'), 'Precondition: the stub has no host relation');
        $this->assertSame([2, 3], FulfilmentLines::stockLines($legacyOrder)->map(fn (Model $line): int => (int) $line->getAttribute('quantity'))->sort()->values()->all());
        $this->assertTrue(FulfilmentLines::hasPhysicalLines($legacyOrder));

        OrderItem::query()->where('order_id', $order->id)->update(['is_virtual' => true]);

        $this->assertFalse(FulfilmentLines::hasPhysicalLines($this->orderWithoutHostRelation($order)), 'Only virtual lines: nothing ships');
    }

    public function test_with_the_host_relation_a_gift_purchase_line_is_not_deducted(): void
    {
        $this->requireGiftHost();
        Bus::fake();

        $product = $this->makeProduct(stockQty: 100, reserved: 2);
        $order = $this->makeUnpaidOrder($product, quantity: 2);
        $this->addLine($order, $product, quantity: 3, attributes: ['is_gift' => true]);

        $this->assertTrue(app(MarkOrderAsPaid::class)->handle($order, 'test-gateway'));

        $product->refresh();
        $this->assertSame(98, $product->stock_qty, 'Only the own line: 100 - 2, the gift line is deducted at redemption');
        $this->assertSame(0, $product->reserved_stock);
        $this->assertSame(OrderStatus::PROCESSING, $order->fresh()->status_id);
    }

    public function test_with_the_host_relation_a_gift_only_order_takes_no_stock_and_completes(): void
    {
        $this->requireGiftHost();
        Bus::fake();

        $product = $this->makeProduct(stockQty: 100);
        $order = $this->makeUnpaidOrder($product, quantity: 2, attributes: ['stock_reserved_at' => null]);
        OrderItem::query()->where('order_id', $order->id)->update(['is_gift' => true]);

        $this->assertTrue(app(MarkOrderAsPaid::class)->handle($order->refresh(), 'test-gateway'));

        $this->assertSame(100, $product->fresh()->stock_qty);
        $this->assertSame(OrderStatus::COMPLETED, $order->fresh()->status_id, 'A gift voucher ships nothing');
    }

    public function test_with_the_host_relation_a_released_reservation_leaves_the_gift_line_out(): void
    {
        $this->requireGiftHost();

        // 2 reserved by this order's own line, 3 held by other pending orders.
        $product = $this->makeProduct(stockQty: 100, reserved: 5);
        $order = $this->makeUnpaidOrder($product, quantity: 2);
        $this->addLine($order, $product, quantity: 3, attributes: ['is_gift' => true]);

        $this->assertTrue(app(ReleaseOrderStock::class)->handle($order));

        $this->assertSame(3, $product->fresh()->reserved_stock, 'Released 2, not 5: the other orders keep their 3');
    }

    private function requireGiftHost(): void
    {
        if (!method_exists(Order::class, 'itemsRequiringPhysicalFulfilment') || !Schema::hasColumn('order_items', 'is_gift')) {
            $this->markTestSkipped('This host has no gift vouchers: its Order defines no itemsRequiringPhysicalFulfilment().');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function addLine(Order $order, Product $product, int $quantity, array $attributes = []): void
    {
        OrderItem::factory()->create(array_merge([
            'order_id' => $order->id,
            'itemable_type' => Product::class,
            'itemable_id' => $product->id,
            'item_name' => 'Test product',
            'sku' => $product->sku,
            'quantity' => $quantity,
            'unit_price' => 10000,
            'currency' => 'PLN',
            'is_reward' => false,
            'is_virtual' => false,
        ], $attributes));
    }

    /**
     * The same orders row, read through a model that has normalItems() and nothing else:
     * the Order of a host without gift vouchers, as far as FulfilmentLines can tell.
     */
    private function orderWithoutHostRelation(Order $order): Model
    {
        $stub = new class extends Model
        {
            protected $table = 'orders';

            /**
             * @return HasMany<OrderItem, $this>
             */
            public function normalItems(): HasMany
            {
                return $this->hasMany(OrderItem::class, 'order_id')->where('is_reward', false);
            }
        };

        $legacyOrder = $stub->newQuery()->whereKey($order->id)->firstOrFail();
        $this->assertInstanceOf(Model::class, $legacyOrder);

        return $legacyOrder;
    }
}
