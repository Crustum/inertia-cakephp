<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;

/**
 * Request fixture naming an unknown form class.
 */
#[ValidatedBy(form: 'TestApp\Missing\UnknownForm')]
class UnknownFormData extends RequestData
{
}
