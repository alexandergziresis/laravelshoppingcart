<?php

use Darryldecode\Cart\Cart;
use Darryldecode\Cart\CartCondition;
use Mockery as m;

require_once __DIR__ . '/helpers/SessionMock.php';

class CartRoundingTest extends PHPUnit\Framework\TestCase
{
    public function tearDown(): void
    {
        m::close();
    }

    protected function makeCart($precision, array $config = [])
    {
        $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
        $events->shouldReceive('dispatch');

        return new Cart(new SessionMock(), $events, 'shopping', 'KEY', array_merge(
            require(__DIR__ . '/helpers/configMock.php'),
            ['precision' => $precision],
            $config
        ));
    }

    public function test_without_precision_raw_float_results_are_kept()
    {
        $cart = $this->makeCart(null);
        $cart->add(1, 'A', 67.99, 3);
        $cart->add(2, 'B', 69.25, 1);

        // previous behavior: float noise is not removed
        $this->assertNotSame(273.22, $cart->getSubTotal(false));
        $this->assertEqualsWithDelta(273.22, $cart->getSubTotal(false), 0.0001);
    }

    public function test_precision_removes_float_noise_from_totals()
    {
        $cart = $this->makeCart(2);
        $cart->add(1, 'A', 67.99, 3);
        $cart->add(2, 'B', 69.25, 1);

        $this->assertSame(273.22, $cart->getSubTotal(false));
        $this->assertSame(273.22, $cart->getSubTotalWithoutConditions(false));
        $this->assertSame(273.22, $cart->getTotal(false));
    }

    public function test_item_conditions_are_rounded_per_unit()
    {
        $cart = $this->makeCart(2);
        $cart->add(1, 'A', 67.99, 3, [], new CartCondition([
            'name' => 'Tax', 'type' => 'tax', 'value' => '+10%',
        ]));

        $item = $cart->get(1);

        $this->assertSame(74.79, $item->getPriceWithConditions(false)); // 74.789
        $this->assertSame(224.37, $item->getPriceSumWithConditions(false));
        $this->assertSame(224.37, $cart->getSubTotal(false));
    }

    public function test_cart_conditions_are_rounded_at_every_step()
    {
        $cart = $this->makeCart(2);
        $cart->add(1, 'A', 99.99, 1);
        $cart->condition(new CartCondition(['name' => 'Sale', 'type' => 'sale', 'target' => 'subtotal', 'value' => '-10%']));
        $cart->condition(new CartCondition(['name' => 'VAT', 'type' => 'tax', 'target' => 'total', 'value' => '+7.5%']));

        $this->assertSame(89.99, $cart->getSubTotal(false)); // 89.991
        $this->assertSame(96.74, $cart->getTotal(false));    // 89.99 * 1.075 = 96.739...
    }

    public function test_precision_from_env_string_and_zero_decimals()
    {
        $cart = $this->makeCart('0');
        $cart->add(1, 'A', 10.5, 1);
        $cart->add(2, 'B', 0.4, 1);

        $this->assertSame(11.0, $cart->getSubTotal(false)); // 11 + 0 (each line rounded) -> 11
    }

    public function test_rounding_works_together_with_number_formatting()
    {
        $cart = $this->makeCart(2, ['format_numbers' => true, 'decimals' => 2]);
        $cart->add(1, 'A', 1000.005, 1);

        $this->assertSame('1,000.01', $cart->getTotal());
    }
}
