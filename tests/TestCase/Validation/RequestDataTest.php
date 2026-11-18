<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Validation;

use Cake\Form\Form;
use Cake\Validation\Validator;
use Crustum\InertiaCakephp\Test\TestCase\InertiaTestCase;
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\RequestValidator;
use LogicException;
use TestApp\Controller\Requests\AliasBackedWidgetData;
use TestApp\Controller\Requests\DualSourceData;
use TestApp\Controller\Requests\FormBackedWidgetData;
use TestApp\Controller\Requests\HookBackedWidgetData;
use TestApp\Controller\Requests\MissingSourceData;
use TestApp\Controller\Requests\PrecognitionWidgetData;
use TestApp\Controller\Requests\StrictBackedWidgetData;
use TestApp\Controller\Requests\TableBackedWidgetData;
use TestApp\Controller\Requests\UnknownFormData;
use TestApp\Controller\Requests\UnknownTableData;

/**
 * Attribute-driven request-object base test.
 */
final class RequestDataTest extends InertiaTestCase
{
    /**
     * Construction passes data through without validating.
     *
     * @return void
     */
    public function testCreateFromArray(): void
    {
        $request = TableBackedWidgetData::createFromArray(['name' => 'Ada']);

        $this->assertSame(['name' => 'Ada'], $request->toArray());
    }

    /**
     * Table classes resolve to the shared table validator.
     *
     * @return void
     */
    public function testTableSource(): void
    {
        $validator = TableBackedWidgetData::createFromArray([])->validator();

        $this->assertInstanceOf(Validator::class, $validator);
        $this->assertSame(
            ['name' => ['This field is required']],
            RequestValidator::validate(TableBackedWidgetData::createFromArray([])),
        );
        $this->assertSame(
            [],
            RequestValidator::validate(TableBackedWidgetData::createFromArray(['name' => 'Ada'])),
        );
    }

    /**
     * Registry aliases resolve to the same table validator.
     *
     * @return void
     */
    public function testAliasSource(): void
    {
        $this->assertSame(
            ['name' => ['This field is required']],
            RequestValidator::validate(AliasBackedWidgetData::createFromArray([])),
        );
    }

    /**
     * Named sets resolve per request class.
     *
     * @return void
     */
    public function testNamedSet(): void
    {
        $this->assertSame(
            [],
            RequestValidator::validate(StrictBackedWidgetData::createFromArray(['name' => 'Ada Lovelace'])),
        );
        $this->assertSame(
            ['name' => ['The provided value must be at least `5` characters long']],
            RequestValidator::validate(StrictBackedWidgetData::createFromArray(['name' => 'Ada'])),
        );
    }

    /**
     * Form classes validate through the form path.
     *
     * @return void
     */
    public function testFormSource(): void
    {
        $validator = FormBackedWidgetData::createFromArray([])->validator();

        $this->assertInstanceOf(Form::class, $validator);
        $this->assertSame(
            ['name' => ['This field is required'], 'email' => ['The provided value must be an e-mail address']],
            RequestValidator::validate(FormBackedWidgetData::createFromArray(['email' => 'nope'])),
        );
        $this->assertSame(
            [],
            RequestValidator::validate(FormBackedWidgetData::createFromArray([
                'name' => 'Ada',
                'email' => 'ada@example.com',
            ])),
        );
    }

    /**
     * Request-only additions extend the resolved rules.
     *
     * @return void
     */
    public function testExtendValidator(): void
    {
        $this->assertSame(
            ['code' => ['This field is required']],
            RequestValidator::validate(HookBackedWidgetData::createFromArray([
                'name' => 'Ada',
                'email' => 'ada@example.com',
            ])),
        );
    }

    /**
     * Legacy request objects report no attribute source.
     *
     * @return void
     */
    public function testSourceForLegacy(): void
    {
        $this->assertNull(RequestData::sourceFor(PrecognitionWidgetData::class));
    }

    /**
     * Broken declarations fail loudly.
     *
     * @return void
     */
    public function testMisconfiguredSources(): void
    {
        $this->expectException(LogicException::class);

        MissingSourceData::createFromArray([])->validator();
    }

    /**
     * Competing sources fail loudly.
     *
     * @return void
     */
    public function testDualSources(): void
    {
        $this->expectException(LogicException::class);

        DualSourceData::createFromArray([])->validator();
    }

    /**
     * Unknown table classes fail loudly.
     *
     * @return void
     */
    public function testUnknownTable(): void
    {
        $this->expectException(LogicException::class);

        UnknownTableData::createFromArray([])->validator();
    }

    /**
     * Unknown form classes fail loudly.
     *
     * @return void
     */
    public function testUnknownForm(): void
    {
        $this->expectException(LogicException::class);

        UnknownFormData::createFromArray([])->validator();
    }
}
