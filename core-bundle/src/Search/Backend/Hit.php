<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Search\Backend;

use Contao\CoreBundle\Image\Studio\FigureBuilder;

/**
 * @experimental
 */
final class Hit
{
    private string|null $editUrl = null;

    private array $breadcrumbs = [];

    private string|null $context = null;

    private string|null $visibleType = null;

    private FigureBuilder|null $imageFigureBuilder = null;

    private array $metadata = [];

    private array $publicData = [];

    public function __construct(
        private readonly Document $document,
        private string $title,
        private string $viewUrl,
    ) {
    }

    public function getDocument(): Document
    {
        return $this->document;
    }

    public function getVisibleType(): string
    {
        return $this->visibleType ?? $this->getDocument()->getType();
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getViewUrl(): string
    {
        return $this->viewUrl;
    }

    public function getEditUrl(): string|null
    {
        return $this->editUrl;
    }

    public function getBreadcrumbs(): array
    {
        return $this->breadcrumbs;
    }

    public function getContext(): string|null
    {
        return $this->context;
    }

    public function getImageFigureBuilder(): FigureBuilder|null
    {
        return $this->imageFigureBuilder;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function getPublicData(): array
    {
        return $this->publicData;
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->getDocument()->getId(),
            'type' => $this->getDocument()->getType(),
            'visibleType' => $this->getVisibleType(),
            'title' => $this->getTitle(),
            'viewUrl' => $this->getViewUrl(),
            'editUrl' => $this->getEditUrl(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'context' => $this->getContext(),
            'publicData' => $this->getPublicData(),
        ];
    }

    public function toArray(): array
    {
        return [...$this->toPublicArray(), 'metadata' => $this->getMetadata()];
    }

    public function withTitle(string $title): self
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    public function withViewUrl(string $viewUrl): self
    {
        $clone = clone $this;
        $clone->viewUrl = $viewUrl;

        return $clone;
    }

    public function withEditUrl(string $editUrl): self
    {
        $clone = clone $this;
        $clone->editUrl = $editUrl;

        return $clone;
    }

    public function withBreadcrumbs(array $breadcrumbs): self
    {
        $clone = clone $this;
        $clone->breadcrumbs = $breadcrumbs;

        return $clone;
    }

    public function withContext(string $context): self
    {
        $clone = clone $this;
        $clone->context = $context;

        return $clone;
    }

    public function withImageFigureBuilder(FigureBuilder $figureBuilder): self
    {
        $clone = clone $this;
        $clone->imageFigureBuilder = $figureBuilder;

        return $clone;
    }

    public function withMetadata(array $metadata): self
    {
        $clone = clone $this;
        $clone->metadata = $metadata;

        return $clone;
    }

    public function withPublicData(array $publicData): self
    {
        $clone = clone $this;
        $clone->publicData = $publicData;

        return $clone;
    }

    public function withVisibleType(string $visibleType): self
    {
        $clone = clone $this;
        $clone->visibleType = $visibleType;

        return $clone;
    }
}
