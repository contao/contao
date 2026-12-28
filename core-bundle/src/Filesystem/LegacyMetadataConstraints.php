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
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Intl\Locales;
use Contao\CoreBundle\Util\LocaleUtil;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal remove in Contao 7 when validation no longer reads the DCA
 */
final readonly class LegacyMetadataConstraints
{
    public function __construct(
        private ContaoFramework $framework,
        private TranslatorInterface $translator,
        private Locales $locales,
    ) {
    }

    public function getFields(): array
    {
        $this->framework->initialize();
        $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_files');

        $fields = $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['eval']['metaFields'] ?? [];

        return array_is_list($fields) ? array_fill_keys($fields, []) : $fields;
    }

    /**
     * @param list<Constraint> $registered
     */
    public function getConstraint(string $field, string $locale, array|string $config, array $registered): Constraint
    {
        $config = \is_array($config) ? $config : ['attributes' => $config];
        $pattern = $config['rgxp'] ?? null;
        $max = preg_match('/(?:^|\s)maxlength\s*=\s*["\']?(\d+)/i', $config['attributes'] ?? '', $matches) ? (int) $matches[1] : null;

        if (!$pattern && null === $max) {
            return new Assert\Type('string');
        }

        // Matching rules suppress deprecations only. Symfony constraints can normalize
        // values, accept non-strings or skip empty strings that the DCA rejects.
        $legacyPattern = $pattern;
        $legacyMax = $max;

        foreach ($registered as $rule) {
            foreach ($rule instanceof Assert\Sequentially ? (array) $rule->constraints : [$rule] as $constraint) {
                if ($constraint instanceof Assert\Length && $constraint->max === $max) {
                    $legacyMax = null;
                }

                if ($constraint instanceof Assert\Regex && $constraint->pattern === $pattern) {
                    $legacyPattern = null;
                }
            }
        }

        if ($legacyPattern || null !== $legacyMax) {
            trigger_deprecation('contao/core-bundle', '6.1', 'Deriving file metadata constraints from "tl_files" metaFields is deprecated. Register Symfony constraints with "contao.filesystem.files_metadata_validator" instead.');
        }

        $key = 'MSC.aw_'.$field;

        $label = $this->translator->trans($key, [], 'contao_default');
        $label = $key === $label ? $field : $label;

        $locale = LocaleUtil::formatAsLocale($locale);
        $language = $this->locales->getDisplayNames([$locale])[$locale] ?? $locale;
        $constraints = [new Assert\Type('string')];

        if ($pattern) {
            $template = $config['rgxpErrMsg'] ?? $this->translator->trans('tl_files.metaRgxpError', [], 'contao_tl_files');
            $message = \sprintf($template, $label, $language, $pattern);

            // Symfony's Regex ignores empty strings even if the pattern rejects them.
            if (!preg_match($pattern, '')) {
                $constraints[] = new Assert\NotBlank(message: $message, allowNull: true);
            }

            $constraints[] = new Assert\Regex($pattern, message: $message);
        }

        if (null !== $max) {
            $constraints[] = new Assert\Length(max: $max, maxMessage: $this->translator->trans('ERR.maxlength', [$label.' ('.$language.')', $max], 'contao_default'));
        }

        return new Assert\Sequentially($constraints);
    }
}
