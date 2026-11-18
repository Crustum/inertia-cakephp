<?php
declare(strict_types=1);

namespace TestApp\Controller\Requests;

use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidatedBy;
use TestApp\Model\Table\WidgetsTable;

/**
 * Table-backed request fixture resolved by class name.
 */
#[ValidatedBy(table: WidgetsTable::class)]
class TableBackedWidgetData extends RequestData
{
}
