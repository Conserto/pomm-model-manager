<?php
/*
 * This file is part of Pomm's ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Generator;

use PommProject\Foundation\ParameterHolder;
use PommProject\ModelManager\Exception\GeneratorException;

/**
 * Entity generator.
 *
 * @copyright 2014 - 2015 Grégoire HUBERT
 * @author    Grégoire HUBERT
 * @license   X11 {@link http://opensource.org/licenses/mit-license.php}
 * @see       BaseGenerator
 */
class EntityGenerator extends BaseGenerator
{
    /**
     * Generate Entity file.
     *
     * @throws GeneratorException when the flexible container is not a class name
     * @see BaseGenerator
     */
    public function generate(ParameterHolder $input, array $output = []): array
    {
        $flexibleContainer = $this->flexibleContainer ?? '';

        if (preg_match('/^\\\\?[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*(\\\\[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)*\z/', $flexibleContainer) !== 1) {
            throw new GeneratorException(sprintf(
                "The flexible container '%s' is not a class name (relation '%s.%s').",
                $flexibleContainer,
                $this->schema,
                $this->relation
            ));
        }

        $flexibleContainerClass = array_reverse(explode('\\', $flexibleContainer))[0];
        $className = $this->getClassName($input, [$flexibleContainerClass]);

        $this
            ->checkOverwrite($input)
            ->outputFileCreation($output)
            ->saveFile(
                $this->filename,
                $this->mergeTemplate(
                    [
                        'namespace' => $this->namespace,
                        'entity'    => $className,
                        'relation'  => $this->phpDocText($this->relation),
                        'schema'    => $this->phpDocText($this->schema),
                        'flexible_container' => ltrim($flexibleContainer, '\\'),
                        'flexible_container_class' => $flexibleContainerClass,
                    ]
                )
            );

        return $output;
    }

    /** @see BaseGenerator */
    protected function getCodeTemplate(): string
    {
        return <<<'__WRAP'
<?php

namespace {:namespace:};

use {:flexible_container:};

/**
 * Flexible entity for relation
 * {:schema:}.{:relation:}
 *
 * @see FlexibleEntity
 */
class {:entity:} extends {:flexible_container_class:}
{
}

__WRAP;
    }
}
