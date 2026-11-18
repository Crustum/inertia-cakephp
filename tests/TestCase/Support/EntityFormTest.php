<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Test\TestCase\Support;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;
use Cake\Validation\Validator;
use Crustum\InertiaCakephp\Support\EntityForm;

/**
 * Entity form state test.
 */
class EntityFormTest extends TestCase
{
    /**
     * Table aliases registered for the test.
     *
     * @var array<int, string>
     */
    protected array $aliases = [];

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        foreach ($this->aliases as $alias) {
            TableRegistry::getTableLocator()->remove($alias);
        }

        parent::tearDown();
    }

    /**
     * Register a table with schema and default validator.
     *
     * @param string $alias Table alias
     * @return \Cake\ORM\Table
     */
    protected function table(string $alias): Table
    {
        $this->aliases[] = $alias;

        $table = TableRegistry::getTableLocator()->get($alias, [
            'table' => 'articles',
            'schema' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string', 'length' => 255],
                'body' => ['type' => 'text', 'null' => true],
            ],
        ]);

        $validator = new Validator();
        $validator
            ->requirePresence('title', 'create')
            ->notEmptyString('title');

        $table->setValidator('default', $validator);

        return $table;
    }

    /**
     * New entity with errors and source.
     *
     * @param string $alias Table alias
     * @return \Cake\Datasource\EntityInterface
     */
    protected function entity(string $alias): EntityInterface
    {
        $table = $this->table($alias);

        $entity = $table->newEmptyEntity();
        $entity->set('title', '');
        $entity->setError('title', ['_empty' => 'This field cannot be left empty']);
        $entity->setError('body', ['ruleOne' => 'First problem', 'ruleTwo' => 'Second problem']);

        return $entity;
    }

    /**
     * Errors keep every message per field; required comes from the default validator.
     *
     * @return void
     */
    public function testDescribeKeepsAllMessagesAndRequired(): void
    {
        $state = EntityForm::describe($this->entity('Articles'));

        $this->assertSame(['This field cannot be left empty'], $state['errors']['title']);
        $this->assertSame(
            ['First problem', 'Second problem'],
            array_values((array)$state['errors']['body']),
        );
        $this->assertSame(['title'], $state['required']);
    }

    /**
     * A single entity maps to the flat default bag.
     *
     * @return void
     */
    public function testCollectSingleEntityIsFlat(): void
    {
        $collected = EntityForm::collect(['article' => $this->entity('ArticlesSingle')]);

        $this->assertArrayHasKey('title', $collected['errors']);
        $this->assertSame(['title'], $collected['required']);
    }

    /**
     * Several entities map to named bags.
     *
     * @return void
     */
    public function testCollectSeveralEntitiesIsKeyed(): void
    {
        $collected = EntityForm::collect([
            'one' => $this->entity('ArticlesOne'),
            'two' => $this->entity('ArticlesTwo'),
        ]);

        $this->assertArrayHasKey('one', $collected['errors']);
        $this->assertArrayHasKey('two', $collected['errors']);
        $this->assertArrayHasKey('one', $collected['required']);
    }

    /**
     * Entities without errors contribute no errors key.
     *
     * @return void
     */
    public function testCollectWithoutErrorsOmitsErrorsKey(): void
    {
        $table = $this->table('ArticlesClean');
        $entity = $table->newEmptyEntity();

        $collected = EntityForm::collect(['article' => $entity]);

        $this->assertArrayNotHasKey('errors', $collected);
        $this->assertSame(['title'], $collected['required']);
    }

    /**
     * Non-entities are ignored.
     *
     * @return void
     */
    public function testCollectIgnoresNonEntities(): void
    {
        $this->assertSame([], EntityForm::collect(['user' => ['name' => 'Evgeny']]));
    }

    /**
     * Unresolvable tables degrade to an empty required list.
     *
     * @return void
     */
    public function testRequiredDegradesWithoutTable(): void
    {
        $entity = new Entity(['title' => 'x'], ['source' => 'Missing']);
        $entity->setError('title', ['_empty' => 'Required']);

        $state = EntityForm::describe($entity);

        $this->assertSame(['title' => ['Required']], $state['errors']);
        $this->assertSame([], $state['required']);
    }
}
