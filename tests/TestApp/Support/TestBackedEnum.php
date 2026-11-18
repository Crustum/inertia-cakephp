<?php
declare(strict_types=1);

namespace TestApp\Support;

/**
 * String backed enum for tests.
 */
enum TestBackedEnum: string
{
    /**
     * Foo case.
     */
    case Foo = 'foo-value';
}
