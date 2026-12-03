<?php
/*
 * This file is part of the PommProject/ModelManager package.
 *
 * (c) 2014 - 2015 Grégoire HUBERT <hubert.greg@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace PommProject\ModelManager\Tester;

use PommProject\Foundation\Exception\FoundationException;
use PommProject\Foundation\Tester\FoundationSessionTestCase;
use PommProject\ModelManager\Session;
use PommProject\ModelManager\SessionBuilder;

/**
 * Session aware PHPUnit test case. This uses ModelManager's session builder to ensure all poolers are loaded.
 *
 * Sessions built with buildSession() are shut down after each test (see Foundation's VanillaSessionTestCase): do not
 * share them between tests.
 *
 * @copyright 2014 - 2015 Grégoire HUBERT
 * @author    Grégoire HUBERT
 * @license   X11 {@link http://opensource.org/licenses/mit-license.php}
 * @see       FoundationSessionTestCase
 */
abstract class ModelSessionTestCase extends FoundationSessionTestCase
{
    /** @throws FoundationException */
    protected function buildSession(?string $stamp = null): Session
    {
        /** @var Session $session */
        $session = parent::buildSession($stamp);

        return $session;
    }

    /** @param array<string, mixed> $configuration */
    protected function createSessionBuilder(#[\SensitiveParameter] array $configuration): SessionBuilder
    {
        return new SessionBuilder($configuration);
    }
}
