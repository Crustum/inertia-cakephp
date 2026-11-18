<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;

/**
 * Table-backed request fixture resolved by registry alias.
 */
#[ValidatedBy(table: 'TestApp.Widgets')]
class AliasBackedWidgetData extends RequestData
{
}
