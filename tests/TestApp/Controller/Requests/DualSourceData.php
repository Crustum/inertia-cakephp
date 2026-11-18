<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;
use TestApp\Form\ContactForm;
use TestApp\Model\Table\WidgetsTable;

/**
 * Request fixture with two competing rule sources.
 */
#[ValidatedBy(table: WidgetsTable::class, form: ContactForm::class)]
class DualSourceData extends RequestData
{
}
