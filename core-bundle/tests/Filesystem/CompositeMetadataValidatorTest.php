<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Filesystem;

use Contao\CoreBundle\Filesystem\CompositeMetadataValidator;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\MetadataValidatorInterface;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

class CompositeMetadataValidatorTest extends TestCase
{
    public function testCollectsViolationsOnlyForTheMatchingIdentity(): void
    {
        $path = new PathReference('files', 'photos/a.jpg');
        $changes = new MetadataChangeSet(new ExtraMetadata(), new ExtraMetadata(['title' => 'Munich']));
        $validators = [];

        foreach (['First', 'Second'] as $message) {
            $validator = $this->createMock(MetadataValidatorInterface::class);
            $validator
                ->expects($this->once())
                ->method('validate')
                ->with($this->identicalTo($path), $this->identicalTo($changes))
                ->willReturn(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, 'title', 'Munich')]))
            ;

            $validators[] = static fn () => $validator;
        }

        $composite = new CompositeMetadataValidator([
            'files' => $validators,
            'photos' => [fn () => $this->fail('Unexpected validator initialization.')],
        ]);

        $this->assertCount(0, $composite->validate(new PathReference('other', 'photos/a.jpg'), $changes));
        $this->assertCount(2, $composite->validate($path, $changes));
    }
}
