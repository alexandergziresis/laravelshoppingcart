<?php

use Darryldecode\Cart\Cart;
use Darryldecode\Cart\Exceptions\InvalidItemException;
use Darryldecode\Cart\Exceptions\UnknownModelException;
use Darryldecode\Cart\ItemCollection;
use Darryldecode\Tests\helpers\MockProduct;
use Mockery as m;

require_once __DIR__ . '/helpers/SessionMock.php';

class CartSecurityTest extends PHPUnit\Framework\TestCase
{
    /**
     * @var Cart
     */
    protected $cart;

    public function setUp(): void
    {
        $this->cart = $this->makeCart(require(__DIR__ . '/helpers/configMock.php'));
    }

    public function tearDown(): void
    {
        m::close();
    }

    protected function makeCart(array $config)
    {
        $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
        $events->shouldReceive('dispatch');

        return new Cart(new SessionMock(), $events, 'shopping', 'SAMPLESESSIONKEY', $config);
    }

    // ---------------------------------------------------------------
    // update() validation
    // ---------------------------------------------------------------

    public function test_update_on_missing_item_returns_false_and_does_not_create_it()
    {
        $this->assertFalse($this->cart->update(999, ['quantity' => 2]));
        $this->assertTrue($this->cart->isEmpty());
    }

    public function test_absolute_quantity_update_rejects_negative_values()
    {
        $this->cart->add(1, 'Item', 100, 2);

        try {
            $this->cart->update(1, ['quantity' => ['relative' => false, 'value' => -5]]);
            $this->fail('Expected InvalidItemException');
        } catch (InvalidItemException $e) {
        }

        $this->assertEquals(2, $this->cart->get(1)->quantity);
        $this->assertEquals(200, $this->cart->getSubTotal());
    }

    public function test_absolute_quantity_update_rejects_zero_and_non_numeric_values()
    {
        $this->cart->add(1, 'Item', 100, 2);

        foreach ([0, '0', 'abc', null] as $value) {
            try {
                $this->cart->update(1, ['quantity' => ['relative' => false, 'value' => $value]]);
                $this->fail('Expected InvalidItemException for ' . var_export($value, true));
            } catch (InvalidItemException $e) {
            }
        }

        $this->assertEquals(2, $this->cart->get(1)->quantity);
    }

    public function test_absolute_quantity_update_still_accepts_valid_values()
    {
        $this->cart->add(1, 'Item', 100, 2);

        $this->cart->update(1, ['quantity' => ['relative' => false, 'value' => 7]]);

        $this->assertEquals(7, $this->cart->get(1)->quantity);
    }

    public function test_relative_quantity_reduction_below_one_is_still_ignored()
    {
        $this->cart->add(1, 'Item', 100, 2);

        $this->cart->update(1, ['quantity' => -5]);

        $this->assertEquals(2, $this->cart->get(1)->quantity);
    }

    public function test_update_rejects_negative_price()
    {
        $this->cart->add(1, 'Item', 100, 1);

        $this->expectException(InvalidItemException::class);

        try {
            $this->cart->update(1, ['price' => -100]);
        } finally {
            $this->assertEquals(100, $this->cart->get(1)->price);
        }
    }

    public function test_update_rejects_non_numeric_price()
    {
        $this->cart->add(1, 'Item', 100, 1);

        $this->expectException(InvalidItemException::class);

        $this->cart->update(1, ['price' => 'abc']);
    }

    public function test_update_normalizes_string_price()
    {
        $this->cart->add(1, 'Item', 100, 1);

        $this->cart->update(1, ['price' => '98.67']);

        $this->assertSame(98.67, $this->cart->get(1)->price);
    }

    public function test_update_rejects_changing_the_item_id()
    {
        $this->cart->add(1, 'Item', 100, 1);

        $this->expectException(InvalidItemException::class);

        $this->cart->update(1, ['id' => 2]);
    }

    public function test_update_rejects_empty_name()
    {
        $this->cart->add(1, 'Item', 100, 1);

        $this->expectException(InvalidItemException::class);

        $this->cart->update(1, ['name' => '']);
    }

    public function test_add_rejects_negative_price()
    {
        $this->expectException(InvalidItemException::class);

        $this->cart->add(1, 'Item', -10, 1);
    }

    public function test_add_rejects_non_numeric_price_instead_of_casting_it_to_zero()
    {
        $this->expectException(InvalidItemException::class);

        $this->cart->add(1, 'Item', 'abc', 1);
    }

    public function test_add_accepts_numeric_string_price()
    {
        $this->cart->add(1, 'Item', '98.67', 1);

        $this->assertSame(98.67, $this->cart->get(1)->price);
    }

    // ---------------------------------------------------------------
    // associated model
    // ---------------------------------------------------------------

    public function test_add_rejects_associated_model_that_is_not_eloquent()
    {
        $this->expectException(UnknownModelException::class);

        $this->cart->add([
            'id' => 1,
            'name' => 'Item',
            'price' => 10,
            'quantity' => 1,
            'associatedModel' => \ArrayObject::class,
        ]);
    }

    public function test_add_rejects_associated_model_that_does_not_exist()
    {
        $this->expectException(UnknownModelException::class);

        $this->cart->add(1, 'Item', 10, 1, [], [], 'App\\Does\\Not\\Exist');
    }

    public function test_associate_rejects_class_that_is_not_eloquent()
    {
        $this->expectException(UnknownModelException::class);
        $this->expectExceptionMessage('is not an Eloquent model');

        $this->cart->add(1, 'Item', 10, 1)->associate(\ArrayObject::class);
    }

    public function test_associate_rejects_object_that_is_not_eloquent()
    {
        $this->expectException(UnknownModelException::class);

        $this->cart->add(1, 'Item', 10, 1)->associate(new \ArrayObject());
    }

    public function test_associate_accepts_eloquent_model_instance()
    {
        $this->cart->add(455, 'Item', 10, 1)->associate(new MockProduct());

        $this->assertInstanceOf(MockProduct::class, $this->cart->get(455)->model);
    }

    public function test_update_rejects_associated_model_that_is_not_eloquent()
    {
        $this->cart->add(1, 'Item', 10, 1);

        $this->expectException(UnknownModelException::class);

        $this->cart->update(1, ['associatedModel' => \ArrayObject::class]);
    }

    public function test_item_never_instantiates_a_non_eloquent_class()
    {
        // simulates an item restored from a tampered / legacy session
        $item = new ItemCollection([
            'id' => 1,
            'name' => 'Item',
            'price' => 10,
            'quantity' => 1,
            'associatedModel' => \ArrayObject::class,
        ], require(__DIR__ . '/helpers/configMock.php'));

        $this->assertNull($item->model);
    }

    // ---------------------------------------------------------------
    // totals with number formatting enabled
    // ---------------------------------------------------------------

    public function test_subtotal_without_conditions_is_correct_with_thousands_separator()
    {
        $cart = $this->makeCart([
            'format_numbers' => true,
            'decimals' => 2,
            'dec_point' => '.',
            'thousands_sep' => ',',
        ]);

        $cart->add(1, 'Item A', 1500, 2);
        $cart->add(2, 'Item B', 250.5, 1);

        $this->assertEquals(3250.5, $cart->getSubTotalWithoutConditions(false));
        $this->assertSame('3,250.50', $cart->getSubTotalWithoutConditions());
        $this->assertSame('3,000.00', $cart->get(1)->getPriceSum());
        $this->assertEquals(3000, $cart->get(1)->getPriceSum(false));
    }
}
