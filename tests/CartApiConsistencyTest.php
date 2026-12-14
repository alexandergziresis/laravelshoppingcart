<?php

use Darryldecode\Cart\Cart;
use Darryldecode\Cart\CartCondition;
use Darryldecode\Cart\Exceptions\InvalidItemException;
use Darryldecode\Tests\helpers\MockProduct;
use Mockery as m;

require_once __DIR__ . '/helpers/SessionMock.php';

class CartApiConsistencyTest extends PHPUnit\Framework\TestCase
{
    public function tearDown(): void
    {
        m::close();
    }

    protected function makeCart(array $config = [], $events = null)
    {
        if (!$events) {
            $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
            $events->shouldReceive('dispatch');
        }

        return new Cart(new SessionMock(), $events, 'shopping', 'SAMPLESESSIONKEY', array_merge([
            'format_numbers' => true,
            'decimals' => 2,
            'dec_point' => '.',
            'thousands_sep' => ',',
        ], $config));
    }

    // ---------------------------------------------------------------
    // formatting setters
    // ---------------------------------------------------------------

    public function test_format_setters_change_cart_and_item_formatting()
    {
        $cart = $this->makeCart();
        $cart->add(1, 'Item', 1234.5, 2);

        $this->assertSame('2,469.00', $cart->getSubTotal());

        $cart->setDecimals(1)->setDecPoint(',')->setThousandsSep('.');

        $this->assertSame('2.469,0', $cart->getSubTotal());
        $this->assertSame('2.469,0', $cart->getTotal());
        $this->assertSame('2.469,0', $cart->get(1)->getPriceSum());
        $this->assertSame('1.234,5', $cart->get(1)->getPriceWithConditions());
    }

    public function test_format_setters_do_not_create_dynamic_properties()
    {
        $cart = $this->makeCart();
        $cart->setDecimals(3);

        $this->assertFalse(property_exists($cart, 'decimals'));
    }

    // ---------------------------------------------------------------
    // getTotal($formatted)
    // ---------------------------------------------------------------

    public function test_get_total_accepts_formatted_flag()
    {
        $cart = $this->makeCart();
        $cart->add(1, 'Item', 1500, 1);

        $this->assertSame('1,500.00', $cart->getTotal());
        $this->assertEquals(1500, $cart->getTotal(false));

        $cart->condition(new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'target' => 'total',
            'value' => '10%',
        ]));

        $this->assertSame('1,650.00', $cart->getTotal());
        $this->assertEqualsWithDelta(1650, $cart->getTotal(false), 0.0001);
    }

    // ---------------------------------------------------------------
    // fluent API
    // ---------------------------------------------------------------

    public function test_remove_conditions_by_type_is_chainable()
    {
        $cart = $this->makeCart();
        $cart->condition(new CartCondition(['name' => 'A', 'type' => 'promo', 'target' => 'subtotal', 'value' => '-5']));
        $cart->condition(new CartCondition(['name' => 'B', 'type' => 'tax', 'target' => 'subtotal', 'value' => '5%']));

        $this->assertSame($cart, $cart->removeConditionsByType('promo'));
        $this->assertCount(1, $cart->getConditions());
        $this->assertNotNull($cart->getCondition('B'));
    }

    // ---------------------------------------------------------------
    // halted add + associate
    // ---------------------------------------------------------------

    public function test_associate_does_nothing_when_add_was_halted_by_an_event()
    {
        $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
        $events->shouldReceive('dispatch')->with('shopping.adding', m::any(), true)->andReturn(false);
        $events->shouldReceive('dispatch');

        $cart = $this->makeCart([], $events);
        $cart->add(1, 'Item', 10, 1)->associate(MockProduct::class);

        $this->assertTrue($cart->isEmpty());
    }

    public function test_associate_without_a_previous_add_does_nothing()
    {
        $cart = $this->makeCart();
        $cart->associate(MockProduct::class);

        $this->assertTrue($cart->isEmpty());
    }

    // ---------------------------------------------------------------
    // single vs multiple items in add()
    // ---------------------------------------------------------------

    public function test_single_item_array_is_detected_regardless_of_key_order()
    {
        $cart = $this->makeCart();

        // "attributes" (an array) comes first: this used to be mistaken for a list of items
        $cart->add([
            'attributes' => ['size' => 'L'],
            'id' => 1,
            'name' => 'Item',
            'price' => 10,
            'quantity' => 2,
        ]);

        $this->assertCount(1, $cart->getContent());
        $this->assertSame('L', $cart->get(1)->attributes->size);
    }

    public function test_list_of_items_is_still_supported()
    {
        $cart = $this->makeCart();

        $cart->add([
            ['id' => 1, 'name' => 'A', 'price' => 10, 'quantity' => 1],
            ['id' => 2, 'name' => 'B', 'price' => 20, 'quantity' => 1],
        ]);

        $this->assertCount(2, $cart->getContent());
    }

    // ---------------------------------------------------------------
    // validation messages
    // ---------------------------------------------------------------

    public function test_validation_errors_have_readable_messages()
    {
        $cart = $this->makeCart();

        try {
            $cart->add(1, '', 10, 1);
            $this->fail('Expected InvalidItemException');
        } catch (InvalidItemException $e) {
            $this->assertSame('The name field is required.', $e->getMessage());
        }

        try {
            $cart->add(1, 'Item', -1, 1);
            $this->fail('Expected InvalidItemException');
        } catch (InvalidItemException $e) {
            $this->assertSame('The price field must be at least 0.', $e->getMessage());
        }
    }
}
