<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;
use TestApp\Model\Table\WidgetsTable;

/**
 * Table-backed request fixture on a non-default set.
 */
#[ValidatedBy(table: WidgetsTable::class, set: 'strict')]
class StrictBackedWidgetData extends RequestData
{
}
