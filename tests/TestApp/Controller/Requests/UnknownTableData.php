<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;

/**
 * Request fixture naming an unknown table class.
 */
#[ValidatedBy(table: 'TestApp\Missing\UnknownTable')]
class UnknownTableData extends RequestData
{
}
