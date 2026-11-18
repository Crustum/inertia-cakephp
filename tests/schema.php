<?php
declare(strict_types=1);

/**
 * Test database schema for Crustum/InertiaCakephp.
 *
 * @return array<string, mixed>
 */
return [
    'widgets' => [
        'columns' => [
            'id' => ['type' => 'integer', 'autoIncrement' => true],
            'name' => ['type' => 'string', 'length' => 100, 'null' => false],
        ],
        'constraints' => [
            'primary' => ['type' => 'primary', 'columns' => ['id']],
        ],
    ],
];
