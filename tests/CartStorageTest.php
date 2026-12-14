<?php

use Darryldecode\Cart\Cart;
use Darryldecode\Cart\CartCollection;
use Darryldecode\Cart\CartCondition;
use Darryldecode\Cart\CartConditionCollection;
use Darryldecode\Cart\ItemAttributeCollection;
use Darryldecode\Cart\ItemCollection;
use Darryldecode\Tests\helpers\MockProduct;
use Mockery as m;

require_once __DIR__ . '/helpers/SessionMock.php';

/**
 * Session that behaves like Laravel's 'serialization' => 'json' option:
 * every value goes through json_encode / json_decode.
 */
class JsonSessionMock extends SessionMock
{
    public function put($key, $value)
    {
        parent::put($key, json_encode($value));
    }

    public function get($key)
    {
        $value = parent::get($key);

        return is_null($value) ? null : json_decode($value, true);
    }
}

class DiscountCondition extends CartCondition
{
}

class CartStorageTest extends PHPUnit\Framework\TestCase
{
    public function tearDown(): void
    {
        m::close();
    }

    protected function makeCart($session = null)
    {
        $events = m::mock('Illuminate\Contracts\Events\Dispatcher');
        $events->shouldReceive('dispatch');

        return new Cart($session ?: new SessionMock(), $events, 'shopping', 'KEY', require(__DIR__ . '/helpers/configMock.php'));
    }

    protected function fillCart(Cart $cart)
    {
        $cart->add(1, 'Book', 100, 2, ['size' => 'L'], new CartCondition([
            'name' => 'Item sale', 'type' => 'sale', 'value' => '-10%',
        ]));
        $cart->add(2, 'Pen', 10, 3, [], [
            new CartCondition(['name' => 'Fee', 'type' => 'fee', 'value' => '+1']),
            new CartCondition(['name' => 'Promo', 'type' => 'promo', 'value' => '-2']),
        ]);
        $cart->add(455, 'Product', 50, 1)->associate(new MockProduct(455, 'Stored model'));
        $cart->condition(new CartCondition([
            'name' => 'VAT', 'type' => 'tax', 'target' => 'total', 'value' => '10%', 'attributes' => ['label' => 'IVA'],
        ]));
        $cart->condition(new DiscountCondition([
            'name' => 'Coupon', 'type' => 'coupon', 'target' => 'subtotal', 'value' => '-5',
        ]));
    }

    protected function assertNoObjects($value, $path = 'session')
    {
        $this->assertIsNotObject($value, "$path must not be an object");

        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $this->assertNoObjects($child, "$path.$key");
            }
        }
    }

    public function test_session_only_contains_plain_arrays()
    {
        $session = new SessionMock();
        $this->fillCart($this->makeCart($session));

        $this->assertNoObjects($session->get('KEY_cart_items'));
        $this->assertNoObjects($session->get('KEY_cart_conditions'));
    }

    public function test_cart_survives_a_round_trip_through_storage()
    {
        $session = new SessionMock();
        $this->fillCart($this->makeCart($session));

        // a new cart instance reading the same storage = a new request
        $cart = $this->makeCart($session);

        $this->assertCount(3, $cart->getContent());
        $this->assertInstanceOf(ItemAttributeCollection::class, $cart->get(1)->attributes);
        $this->assertSame('L', $cart->get(1)->attributes->size);

        // single item condition keeps its shape, list keeps its shape
        $this->assertInstanceOf(CartCondition::class, $cart->get(1)->conditions);
        $this->assertCount(2, $cart->get(2)->conditions);

        // associated model instance is rebuilt without a query
        $this->assertInstanceOf(MockProduct::class, $cart->get(455)->associatedModel);
        $this->assertSame('Stored model', $cart->get(455)->associatedModel->name);

        // cart conditions keep order, attributes and their class
        $this->assertSame(['VAT', 'Coupon'], $cart->getConditions()->keys()->all());
        $this->assertSame(['label' => 'IVA'], $cart->getCondition('VAT')->getAttributes());
        $this->assertInstanceOf(DiscountCondition::class, $cart->getCondition('Coupon'));

        // (180 + 27 + 50 - 5) * 1.10
        $this->assertEqualsWithDelta(277.2, $cart->getTotal(false), 0.0001);
    }

    public function test_cart_works_with_json_session_serialization()
    {
        $session = new JsonSessionMock();
        $this->fillCart($this->makeCart($session));

        $cart = $this->makeCart($session);

        $this->assertCount(3, $cart->getContent());
        $this->assertSame('L', $cart->get(1)->attributes->size);
        $this->assertSame('Stored model', $cart->get(455)->associatedModel->name);
        $this->assertInstanceOf(DiscountCondition::class, $cart->getCondition('Coupon'));
        $this->assertEqualsWithDelta(277.2, $cart->getTotal(false), 0.0001);

        $cart->update(2, ['quantity' => 1]);
        $cart->remove(1);

        $this->assertEqualsCanonicalizing([2, 455], $cart->getContent()->keys()->all());
        $this->assertEquals(4, $cart->get(2)->quantity);
    }

    public function test_carts_stored_by_previous_versions_are_still_read()
    {
        // format written before 2.1: collections of objects
        $session = new SessionMock();
        $session->put('KEY_cart_items', new CartCollection([
            7 => new ItemCollection([
                'id' => 7,
                'name' => 'Legacy',
                'price' => 20,
                'quantity' => 2,
                'attributes' => new ItemAttributeCollection(['color' => 'red']),
                'conditions' => [new CartCondition(['name' => 'Old', 'type' => 'sale', 'value' => '-5'])],
            ], []),
        ]));
        $session->put('KEY_cart_conditions', new CartConditionCollection([
            'Tax' => new CartCondition(['name' => 'Tax', 'type' => 'tax', 'target' => 'subtotal', 'value' => '+10']),
        ]));

        $cart = $this->makeCart($session);

        $this->assertSame('red', $cart->get(7)->attributes->color);
        $this->assertEquals(40, $cart->getSubTotal(false)); // (20 - 5) * 2 + 10

        // the next write converts the cart to the new format
        $cart->add(8, 'New', 1, 1);

        $this->assertNoObjects($session->get('KEY_cart_items'));
        $this->assertCount(2, $this->makeCart($session)->getContent());
    }

    public function test_tampered_storage_never_instantiates_arbitrary_classes()
    {
        $session = new SessionMock();
        $session->put('KEY_cart_items', [
            1 => [
                'id' => 1, 'name' => 'A', 'price' => 10, 'quantity' => 1, 'attributes' => [],
                'conditions' => [['condition' => ArrayObject::class, 'args' => ['name' => 'X', 'type' => 't', 'value' => '-1']]],
                'associatedModel' => ['model' => ArrayObject::class, 'attributes' => []],
            ],
        ]);
        $session->put('KEY_cart_conditions', [
            'Bad' => ['condition' => ArrayObject::class, 'args' => ['name' => 'Bad', 'type' => 't', 'target' => 'subtotal', 'value' => '-1']],
            'Broken' => ['condition' => CartCondition::class, 'args' => ['name' => ['not' => 'scalar']]],
        ]);

        $cart = $this->makeCart($session);
        $item = $cart->get(1);

        $this->assertSame(CartCondition::class, get_class($item->conditions[0]));
        $this->assertFalse($item->has('associatedModel'));
        $this->assertSame(CartCondition::class, get_class($cart->getCondition('Bad')));
        $this->assertNull($cart->getCondition('Broken'));
    }
}
