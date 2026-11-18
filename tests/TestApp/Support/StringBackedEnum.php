<?php
declare(strict_types=1);

namespace TestApp\Support;

/**
 * String backed enum for tests.
 */
enum StringBackedEnum: string
{
    /**
     * Users index case.
     */
    case UsersIndex = 'UsersPage/Index';
}
