<?php

use Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit', 'Domain');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
*/

expect()->extend('toBeOrderNumber', function () {
    return $this->toMatch('/^ORD-\d{4}-\d+$/');
});
