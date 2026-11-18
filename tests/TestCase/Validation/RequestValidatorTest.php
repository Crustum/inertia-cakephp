<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Validation;

use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\Validation\RequestValidator;
use TestApp\Controller\Requests\PrecognitionWidgetData;

/**
 * Shared request-object validation routine test.
 */
final class RequestValidatorTest extends InertiaTestCase
{
    /**
     * Runs the DTO validator and filters the subset.
     *
     * @return void
     */
    public function testValidate(): void
    {
        $request = PrecognitionWidgetData::createFromArray(['email' => 'not-an-email']);

        $this->assertSame(
            ['name' => ['This field is required'], 'email' => ['The provided value must be an e-mail address']],
            RequestValidator::validate($request),
        );
        $this->assertSame(
            ['email' => ['The provided value must be an e-mail address']],
            RequestValidator::validate($request, ['email']),
        );

        $valid = PrecognitionWidgetData::createFromArray(['name' => 'Ada', 'email' => 'ada@example.com']);

        $this->assertSame([], RequestValidator::validate($valid));
    }
}
