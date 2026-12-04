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

use PommProject\ModelManager\Model\FlexibleEntity;

/** Entity of a relation whose name needs quotes in SQL, pomm_test."Order". */
class QuotedRelation extends FlexibleEntity
{
}
