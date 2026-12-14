<?php
namespace Darryldecode\Tests\helpers;

use Illuminate\Database\Eloquent\Model;

class MockProduct extends Model
{
    protected $guarded = [];

    /**
     * Product constructor.
     *
     * @param int|string $id
     * @param string     $name
     * @param float      $price
     * @param float      $weight
     */
    public function __construct($id = 455, $name = 'Sample Item', $price = 100.99, $weight = 0)
    {
        parent::__construct();

        $this->setRawAttributes([
            'id' => $id,
            'name' => $name,
            'price' => $price,
            'weight' => $weight,
        ]);
    }

    /**
     * Fake lookup so tests don't need a database connection.
     */
    public function find($id)
    {
        return $this;
    }
}
