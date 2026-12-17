<?php

namespace Illuminate\Database\Eloquent;

/**
 * WHMCS ships Eloquent; the tests do not. This stand-in keeps attributes in memory and saves nothing,
 * so a real model class of the module can be loaded in a test that runs in its own process.
 */
if (!class_exists(Model::class)) {
    class Model
    {
        /** @var array<string, mixed> */
        protected $attributes = [];

        /** @var int */
        public $saveCount = 0;

        public function __get($key)
        {
            return $this->attributes[$key] ?? null;
        }

        public function __set($key, $value)
        {
            $this->attributes[$key] = $value;
        }

        public function __isset($key)
        {
            return isset($this->attributes[$key]);
        }

        public function save(array $options = []): bool
        {
            $this->saveCount++;

            return true;
        }
    }
}
