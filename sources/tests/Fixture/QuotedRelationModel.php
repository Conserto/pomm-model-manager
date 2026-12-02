<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tests\Fixture;

use PommProject\ModelManager\Model\Model;
use PommProject\ModelManager\Model\RowStructure;

/**
 * Model of a relation whose name needs quotes in SQL: the structure writes it quoted, the field types of other
 * structures name it as PostgreSQL reports it, pomm_test.Order.
 *
 * @extends Model<QuotedRelation>
 */
class QuotedRelationModel extends Model
{
    public function __construct()
    {
        $this->structure = (new RowStructure())
            ->setRelation('pomm_test."Order"')
            ->addField('id', 'int4');
        $this->flexibleEntityClass = QuotedRelation::class;
    }
}
