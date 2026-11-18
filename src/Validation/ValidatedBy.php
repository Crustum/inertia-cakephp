<?php
declare(strict_types=1);

namespace Crustum\InertiaCakephp\Validation;

use Attribute;
use Cake\Form\Form;
use Cake\ORM\Table;

/**
 * Rule source for a request object.
 *
 * Exactly one source is allowed: a table class (or registry alias) with an
 * optional named validator set, or a form class. Tables keep rules in the
 * model layer; forms own their rules for table-independent actions such as
 * contact or password-reset requests.
 */
#[Attribute(Attribute::TARGET_CLASS)]
class ValidatedBy
{
    /**
     * @param string|null $table Table class, plugin alias (Vendor/Plugin.Alias), or short alias
     * @param string $set Named validator set
     * @param string|null $form Form class
     */
    public function __construct(
        public readonly ?string $table = null,
        public readonly string $set = 'default',
        public readonly ?string $form = null,
    ) {
    }

    /**
     * Check that the table value names a table class.
     *
     * @return bool True for a loadable table class name
     */
    public function hasTableClass(): bool
    {
        return is_string($this->table)
            && $this->table !== ''
            && is_subclass_of($this->table, Table::class);
    }

    /**
     * Check that the form value names a form class.
     *
     * @return bool True for a loadable form class name
     */
    public function hasFormClass(): bool
    {
        return is_string($this->form)
            && $this->form !== ''
            && is_subclass_of($this->form, Form::class);
    }
}
