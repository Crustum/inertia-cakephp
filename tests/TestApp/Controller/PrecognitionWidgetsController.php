<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Controller\Controller;
use Cake\Http\Response;
use Crustum\InertiaCakephp\Validation\RequestData;
use Crustum\InertiaCakephp\Validation\ValidateRequest;
use TestApp\Controller\Requests\PrecognitionWidgetData;
use TestApp\Model\Table\WidgetsTable;

/**
 * Controller fixture exercising request-object parameters.
 */
class PrecognitionWidgetsController extends Controller
{
    /**
     * Whether the action body ran.
     *
     * @var bool
     */
    public bool $actionRan = false;

    /**
     * Plain type-hint binding validated by the factory.
     *
     * @param \TestApp\Controller\Requests\PrecognitionWidgetData $data Validated data
     * @return \Cake\Http\Response Ran marker
     */
    public function add(PrecognitionWidgetData $data): Response
    {
        $this->actionRan = true;

        return $this->response->withStringBody('ran:' . $data->toArray()['name']);
    }

    /**
     * Explicit attribute binding validated by the factory.
     *
     * @param \TestApp\Controller\Requests\PrecognitionWidgetData $data Validated data
     * @return \Cake\Http\Response Ran marker
     */
    public function attributed(#[ValidateRequest] PrecognitionWidgetData $data): Response
    {
        $this->actionRan = true;

        return $this->response->withStringBody('ran:' . $data->toArray()['name']);
    }

    /**
     * Shared request object bound through attribute parameters.
     *
     * @param \Crustum\InertiaCakephp\Validation\RequestData $data Validated data
     * @return \Cake\Http\Response Ran marker
     */
    public function parser(#[ValidateRequest(table: WidgetsTable::class)] RequestData $data): Response
    {
        $this->actionRan = true;

        return $this->response->withStringBody('ran:' . $data->toArray()['name']);
    }

    /**
     * Attribute parameters with an incompatible request class.
     *
     * @param \TestApp\Controller\Requests\PrecognitionWidgetData $data Validated data
     * @return \Cake\Http\Response Ran marker
     */
    public function parserConflict(#[ValidateRequest(table: WidgetsTable::class)] PrecognitionWidgetData $data): Response
    {
        $this->actionRan = true;

        return $this->response->withStringBody('ran:' . $data->toArray()['name']);
    }
}
