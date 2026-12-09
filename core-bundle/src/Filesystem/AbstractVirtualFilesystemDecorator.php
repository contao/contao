<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Filesystem;

/**
 * Extend this class by default. If your decorator needs a different base class,
 * implement VirtualFilesystemInterface and use VirtualFilesystemDecoratorTrait.
 *
 * Both helpers call withStorage($this) on each item returned by get() and
 * listContents(). A read through $item->getStorage() then runs through your
 * decorator, including any readStream() override. If you override get() or
 * listContents(), call parent::get() or parent::listContents() to keep this
 * behavior. For items you return directly, use $item->withStorage($this).
 *
 * In Symfony service configuration, pass '@.inner' as the $inner constructor
 * argument. If you define your own constructor, call parent::__construct($inner).
 *
 * @experimental
 */
abstract class AbstractVirtualFilesystemDecorator implements VirtualFilesystemInterface
{
    /**
     * @phpstan-use VirtualFilesystemDecoratorTrait<VirtualFilesystemInterface>
     */
    use VirtualFilesystemDecoratorTrait;

    public function __construct(VirtualFilesystemInterface $inner)
    {
        $this->inner = $inner;
    }
}
