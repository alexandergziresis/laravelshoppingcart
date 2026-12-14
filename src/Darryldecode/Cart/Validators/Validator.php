<?php namespace Darryldecode\Cart\Validators;

use Illuminate\Container\Container;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;

abstract class Validator {

    /**
     * Stand-alone factory used when the package runs outside a Laravel application.
     *
     * @var Factory|null
     */
    protected static $factory;

    /**
     * Default messages for the rules used by the package, so errors are readable
     * even without the application's language files.
     *
     * @var array
     */
    protected static $messages = [
        'validation.required' => 'The :attribute field is required.',
        'validation.numeric' => 'The :attribute field must be a number.',
        'validation.min.numeric' => 'The :attribute field must be at least :min.',
    ];

    /**
     * Get the validation factory: the application's one when available
     * (so its translations are used), otherwise a stand-alone instance.
     *
     * @return \Illuminate\Contracts\Validation\Factory
     */
    public static function instance()
    {
        $container = Container::getInstance();

        if ($container->bound('validator')) {
            return $container->make('validator');
        }

        if ( ! static::$factory)
        {
            $translator = new Translator(new ArrayLoader(), 'en');
            $translator->addLines(static::$messages, 'en');

            static::$factory = new Factory($translator);
        }

        return static::$factory;
    }

    public static function __callStatic($method, $args)
    {
        return static::instance()->$method(...$args);
    }
}
