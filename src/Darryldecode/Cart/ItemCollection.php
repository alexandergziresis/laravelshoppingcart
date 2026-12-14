<?php namespace Darryldecode\Cart;

/**
 * Created by PhpStorm.
 * User: darryl
 * Date: 1/17/2015
 * Time: 11:03 AM
 */

use Darryldecode\Cart\Helpers\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ItemCollection extends Collection
{

    /**
     * Sets the config parameters.
     *
     * @var
     */
    protected $config;

    /**
     * ItemCollection constructor.
     * @param array|mixed $items
     * @param $config
     */
    public function __construct($items, $config = [])
    {
        parent::__construct($items);

        $this->config = $config;
    }

    /**
     * Replace the formatting config used by this item.
     *
     * @param array $config
     * @return $this
     */
    public function setConfig($config)
    {
        $this->config = $config;

        return $this;
    }

    /**
     * get the sum of price
     *
     * @param bool $formatted
     * @return mixed|null
     */
    public function getPriceSum($formatted = true)
    {
        return Helpers::formatValue(Helpers::roundValue($this->price * $this->quantity, $this->config), $formatted, $this->config);
    }

    /**
     * Plain array representation used to persist the item (no PHP objects).
     *
     * @return array
     */
    public function toStorage()
    {
        $data = $this->all();

        $attributes = $this->get('attributes');
        $data['attributes'] = $attributes instanceof Collection ? $attributes->all() : (array) $attributes;

        $conditions = $this->get('conditions');
        if ($conditions instanceof CartCondition) {
            $data['conditions'] = $conditions->toStorage();
        } elseif (is_array($conditions)) {
            $data['conditions'] = array_map(function ($condition) {
                return $condition instanceof CartCondition ? $condition->toStorage() : $condition;
            }, $conditions);
        }

        // a model instance is stored as its class and attributes, it is rebuilt without a query
        $model = $this->get('associatedModel');
        if ($model instanceof Model) {
            $data['associatedModel'] = array(
                'model' => get_class($model),
                'attributes' => $model->getAttributes(),
            );
        }

        return $data;
    }

    /**
     * Rebuild an item from the array produced by toStorage().
     *
     * @param array $data
     * @param array $config
     * @return static
     */
    public static function fromStorage(array $data, $config = [])
    {
        $data['attributes'] = new ItemAttributeCollection(isset($data['attributes']) ? (array) $data['attributes'] : array());

        $conditions = isset($data['conditions']) ? $data['conditions'] : array();
        if (is_array($conditions) && CartCondition::isStorage($conditions)) {
            // a single condition
            $conditions = CartCondition::fromStorage($conditions) ?: array();
        } elseif (is_array($conditions)) {
            $conditions = array_filter(array_map(function ($condition) {
                return is_array($condition) ? CartCondition::fromStorage($condition) : $condition;
            }, $conditions), function ($condition) {
                return $condition instanceof CartCondition;
            });
        } elseif (!$conditions instanceof CartCondition) {
            $conditions = array();
        }
        $data['conditions'] = $conditions;

        if (isset($data['associatedModel']) && is_array($data['associatedModel'])) {
            $model = isset($data['associatedModel']['model']) ? $data['associatedModel']['model'] : null;

            if (is_string($model) && is_subclass_of($model, Model::class)) {
                $data['associatedModel'] = (new $model())->newFromBuilder(
                    isset($data['associatedModel']['attributes']) ? (array) $data['associatedModel']['attributes'] : array()
                );
            } else {
                unset($data['associatedModel']);
            }
        }

        return new static($data, $config);
    }

    public function __get($name)
    {
        if ($this->has($name) || $name == 'model') {
            return !is_null($this->get($name)) ? $this->get($name) : $this->getAssociatedModel();
        }
        return null;
    }

    /**
     * return the associated model of an item
     *
     * @return bool
     */
    protected function getAssociatedModel()
    {
        if (!$this->has('associatedModel')) {
            return null;
        }

        $associatedModel = $this->get('associatedModel');

        // only ever instantiate Eloquent models, never an arbitrary class
        if (!is_a($associatedModel, Model::class, true)) {
            return null;
        }

        return with(new $associatedModel())->find($this->get('id'));
    }

    /**
     * check if item has conditions
     *
     * @return bool
     */
    public function hasConditions()
    {
        if (!isset($this['conditions'])) return false;
        if (is_array($this['conditions'])) {
            return count($this['conditions']) > 0;
        }
        $conditionInstance = "Darryldecode\\Cart\\CartCondition";
        if ($this['conditions'] instanceof $conditionInstance) return true;

        return false;
    }

    /**
     * check if item has conditions
     *
     * @return mixed|null
     */
    public function getConditions()
    {
        if (!$this->hasConditions()) return [];
        return $this['conditions'];
    }

    /**
     * get the single price in which conditions are already applied
     * @param bool $formatted
     * @return mixed|null
     */
    public function getPriceWithConditions($formatted = true)
    {
        $originalPrice = $this->price;
        $newPrice = 0.00;
        $processed = 0;

        if ($this->hasConditions()) {
            if (is_array($this->conditions)) {
                foreach ($this->conditions as $condition) {
                    ($processed > 0) ? $toBeCalculated = $newPrice : $toBeCalculated = $originalPrice;
                    $newPrice = Helpers::roundValue($condition->applyCondition($toBeCalculated), $this->config);
                    $processed++;
                }
            } else {
                $newPrice = Helpers::roundValue($this['conditions']->applyCondition($originalPrice), $this->config);
            }

            return Helpers::formatValue($newPrice, $formatted, $this->config);
        }
        return Helpers::formatValue($originalPrice, $formatted, $this->config);
    }

    /**
     * get the sum of price in which conditions are already applied
     * @param bool $formatted
     * @return mixed|null
     */
    public function getPriceSumWithConditions($formatted = true)
    {
        return Helpers::formatValue(
            Helpers::roundValue($this->getPriceWithConditions(false) * $this->quantity, $this->config),
            $formatted,
            $this->config
        );
    }
}
