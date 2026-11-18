<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;
use TestApp\Form\ContactForm;

/**
 * Form-backed request fixture for table-independent actions.
 */
#[ValidatedBy(form: ContactForm::class)]
class FormBackedWidgetData extends RequestData
{
}
