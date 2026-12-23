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

use Contao\Controller;
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Util\LocaleUtil;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @experimental
 */
class FilesMetadataValidator implements MetadataValidatorInterface
{
    /**
     * @var array<string, list<Constraint>>
     */
    private array $fields = [];

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly TranslatorInterface $translator,
        private readonly Locales $locales,
        private readonly ContaoFramework $framework,
    ) {
    }

    public static function createWithDefaults(ValidatorInterface $validator, TranslatorInterface $translator, Locales $locales, ContaoFramework $framework): self
    {
        $metadataValidator = new self($validator, $translator, $locales, $framework);
        $metadataValidator->addField(Metadata::VALUE_TITLE, new Assert\Length(max: 255, maxMessage: 'ERR.maxlength'));
        $metadataValidator->addField(Metadata::VALUE_ALT, new Assert\Length(max: 255, maxMessage: 'ERR.maxlength'));
        $metadataValidator->addField(Metadata::VALUE_URL, new Assert\Length(max: 2048, maxMessage: 'ERR.maxlength'));
        $metadataValidator->addField(Metadata::VALUE_CAPTION);
        $metadataValidator->addField(Metadata::VALUE_DESCRIPTION);
        $metadataValidator->addField(
            Metadata::VALUE_LICENSE,
            new Assert\Regex('#(^$|^{{link_url::.+$|^https?://.+$)#', message: 'tl_files.licenseRgxpError'),
            new Assert\Length(max: 255, maxMessage: 'ERR.maxlength'),
        );

        return $metadataValidator;
    }

    /**
     * Missing fields are validated as null for each submitted locale.
     */
    public function addField(string $field, Constraint ...$constraints): void
    {
        $this->fields[$field] = [...($this->fields[$field] ?? []), ...$constraints];
    }

    public function validate(MetadataUpdate $update): ConstraintViolationListInterface
    {
        $localized = $update->proposed->getLocalizedValues();

        if (null === $localized || $localized === $update->current->getLocalizedValues()) {
            return new ConstraintViolationList();
        }

        // TODO Remove DCA field discovery and the framework dependency in Contao 7.0
        $legacy = $this->getLegacyFields();
        $defaults = array_fill_keys(array_keys($this->fields), null);

        $locales = [];

        foreach (array_keys($localized) as $locale) {
            $locales[$locale] = LocaleUtil::formatAsLocale((string) $locale);
        }

        $languages = $this->locales->getDisplayNames($locales);
        $constraints = [];

        foreach ($localized as $locale => $metadata) {
            $legacyFields = array_intersect_key($legacy, $metadata);
            $localized[$locale] += $defaults;
            $language = $languages[$locales[$locale]] ?? $locales[$locale];
            $rules = [];

            foreach (array_keys($this->fields + $legacyFields) as $field) {
                $label = $this->getFieldLabel($field);
                $fieldConstraints = $this->fields[$field] ?? [];

                // TODO Use only the registered constraints in Contao 7.0
                if (!empty($legacyFields[$field])) {
                    $fieldConstraints = [...$fieldConstraints, ...$this->getLegacyConstraints($legacyFields[$field], $label, $language)];
                }

                $rules[$field] = $this->getFieldConstraints($fieldConstraints, $label, $language);
            }

            $constraints[$locale] = new Assert\Collection(fields: $rules, allowExtraFields: true);
        }

        return $this->validator->validate($localized, new Assert\Collection(fields: $constraints));
    }

    private function getFieldLabel(string $field): string
    {
        $key = 'MSC.aw_'.$field;
        $label = $this->translator->trans($key, [], 'contao_default');

        return $key === $label ? $field : $label;
    }

    /**
     * @param list<Constraint> $rules
     */
    private function getFieldConstraints(array $rules, string $label, string $language): Assert\Sequentially
    {
        $constraints = [new Assert\Type('string', message: $this->translator->trans('ERR.invalid', [], 'contao_default'))];

        foreach ($rules as $rule) {
            // Messages are specific to the locale, so leave the registered constraints untouched
            $constraint = clone $rule;

            if ($constraint instanceof Assert\Length && 'ERR.maxlength' === $constraint->maxMessage) {
                $constraint->maxMessage = $this->translator->trans('ERR.maxlength', [$label.' ('.$language.')', $constraint->max], 'contao_default');
            }

            if ($constraint instanceof Assert\Regex && str_starts_with($constraint->message, 'tl_files.')) {
                $template = $this->translator->trans($constraint->message, [], 'contao_tl_files');
                $constraint->message = \sprintf($template, $label, $language, $constraint->pattern);
            }

            $constraints[] = $constraint;
        }

        return new Assert\Sequentially($constraints);
    }

    /**
     * @deprecated since Contao 6.1, to be removed in Contao 7.0, use addField() instead
     */
    private function getLegacyFields(): array
    {
        $this->framework->initialize();
        $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_files');

        $metaFields = $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] ?? [];

        if (array_is_list($metaFields)) {
            return array_fill_keys($metaFields, []);
        }

        $fields = [];

        foreach ($metaFields as $name => $config) {
            $fields[$name] = [];
            $config = \is_array($config) ? $config : ['attributes' => $config];

            if (!empty($config['rgxp'])) {
                $fields[$name] = $config;
            }

            if (preg_match('/(?:^|\s)maxlength\s*=\s*["\']?(\d+)/i', $config['attributes'] ?? '', $matches)) {
                $max = (int) $matches[1];

                // The widget also renders the registered limits as HTML attributes
                if (!array_any($this->fields[$name] ?? [], static fn (Constraint $rule) => $rule instanceof Assert\Length && $rule->max === $max)) {
                    $fields[$name]['maxlength'] = $max;
                }
            }
        }

        if (array_filter($fields)) {
            trigger_deprecation('contao/core-bundle', '6.1', 'Deriving file metadata constraints from "tl_files" metaFields is deprecated. Register Symfony constraints with "contao.filesystem.files_metadata_validator" instead.');
        }

        return $fields;
    }

    /**
     * @return list<Constraint>
     *
     * @deprecated since Contao 6.1, to be removed in Contao 7.0, use addField() instead
     */
    private function getLegacyConstraints(array $config, string $label, string $language): array
    {
        $constraints = [];

        if (isset($config['rgxp'])) {
            // Loading tl_files also populates DCA messages referencing the language array
            $default = $this->translator->trans('tl_files.metaRgxpError', [], 'contao_tl_files');
            $message = \sprintf($config['rgxpErrMsg'] ?? $default, $label, $language, $config['rgxp']);

            // Regex skips empty strings even when the configured pattern rejects them
            if (!preg_match($config['rgxp'], '')) {
                $constraints[] = new Assert\NotBlank(message: $message, allowNull: true);
            }

            $constraints[] = new Assert\Regex($config['rgxp'], message: $message);
        }

        if (isset($config['maxlength'])) {
            $constraints[] = new Assert\Length(max: $config['maxlength'], maxMessage: 'ERR.maxlength');
        }

        return $constraints;
    }
}
