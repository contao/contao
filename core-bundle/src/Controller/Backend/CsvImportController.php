<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Controller\Backend;

use Contao\BackendTemplate;
use Contao\CoreBundle\Exception\InternalServerErrorException;
use Contao\CoreBundle\Exception\NotFoundException;
use Contao\CoreBundle\File\UploadSizeProvider;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Util\UrlUtil;
use Contao\DataContainer;
use Contao\FileUpload;
use Contao\Message;
use Contao\TextField;
use Contao\Widget;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class CsvImportController extends AbstractController
{
    final public const SEPARATOR_COMMA = 'comma';

    final public const SEPARATOR_LINEBREAK = 'linebreak';

    final public const SEPARATOR_SEMICOLON = 'semicolon';

    final public const SEPARATOR_TABULATOR = 'tabulator';

    /**
     * @internal
     */
    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        private readonly UploadSizeProvider $uploadSizeProvider,
        private readonly string $projectDir,
        private readonly HtmlSanitizerInterface $htmlSanitizer,
    ) {
    }

    public function importListWizardAction(DataContainer $dc): Response
    {
        if (!$currentRecord = $dc->getCurrentRecord()) {
            throw new NotFoundException('Cannot load record "'.$dc->table.'.id='.$dc->id.'".');
        }

        return $this->importFromTemplate(
            static fn (array $data, array $row): array => [...$data, ...$row],
            $dc,
            'listitems',
            $currentRecord,
            $this->translator->trans('MSC.lw_import.0', [], 'contao_default'),
            true,
        );
    }

    public function importTableWizardAction(DataContainer $dc): Response
    {
        if (!$currentRecord = $dc->getCurrentRecord()) {
            throw new NotFoundException('Cannot load record "'.$dc->table.'.id='.$dc->id.'".');
        }

        return $this->importFromTemplate(
            static function (array $data, array $row): array {
                $data[] = $row;

                return $data;
            },
            $dc,
            'tableitems',
            $currentRecord,
            $this->translator->trans('MSC.tw_import.0', [], 'contao_default'),
        );
    }

    public function importOptionWizardAction(DataContainer $dc): Response
    {
        if (!$currentRecord = $dc->getCurrentRecord()) {
            throw new NotFoundException('Cannot load record "'.$dc->table.'.id='.$dc->id.'".');
        }

        return $this->importFromTemplate(
            static function (array $data, array $row): array {
                $data[] = [
                    'value' => $row[0],
                    'label' => $row[1],
                    'default' => !empty($row[2]) ? 1 : '',
                    'group' => !empty($row[3]) ? 1 : '',
                ];

                return $data;
            },
            $dc,
            'options',
            $currentRecord,
            $this->translator->trans('MSC.ow_import.0', [], 'contao_default'),
        );
    }

    private function importFromTemplate(callable $callback, DataContainer $dc, string $field, array $currentRecord, string|null $submitLabel = null, bool $allowLinebreak = false): Response
    {
        $table = $dc->table;

        if (!$request = $this->requestStack->getCurrentRequest()) {
            throw new InternalServerErrorException('No request object given.');
        }

        $this->framework->initialize();

        if (DataContainer::isFieldExcluded($table, $field)) {
            $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE, $table.'::'.$field);
        }

        $uploader = $this->framework->createInstance(FileUpload::class);

        $template = $this->prepareTemplate($request, $uploader, $allowLinebreak);
        $template->submitLabel = $submitLabel ?? $this->translator->trans('MSC.apply', [], 'contao_default');

        if ($request->request->get('FORM_SUBMIT') === $this->getFormId($request)) {
            try {
                $data = $this->fetchData($uploader, (string) $request->request->get('separator', ''), $callback);
                $data = $this->validateData($data, $dc, $field);
            } catch (\RuntimeException $e) {
                $message = $this->framework->getAdapter(Message::class);
                $message->addError($e->getMessage());

                return new RedirectResponse($request->getUri());
            }

            $this->denyAccessUnlessGranted(ContaoCorePermissions::DC_PREFIX.$table, new UpdateAction($table, $currentRecord, [$field => serialize($data)]));

            $this->connection->update($table, [$field => serialize($data)], ['id' => $currentRecord['id']]);

            return new RedirectResponse($this->getBackUrl($request));
        }

        return new Response($template->parse());
    }

    private function validateData(array $data, DataContainer $dc, string $field): mixed
    {
        $config = $GLOBALS['TL_DCA'][$dc->table]['fields'][$field];
        $class = $GLOBALS['BE_FFL'][$config['inputType'] ?? 'text'] ?? TextField::class;

        /** @var Widget $widget */
        $widget = new $class($class::getAttributesFromDca($config, $field, null, $field, $dc->table, $dc));
        $widget->currentRecord = $dc->id;

        $widget->setInputCallback(
            function () use ($data, $widget): array {
                if (!$widget->allowHtml || $widget->preserveTags) {
                    return $data;
                }

                array_walk_recursive(
                    $data,
                    function (string &$value): void {
                        $value = $this->htmlSanitizer->sanitize($value);
                    },
                );

                return $data;
            },
        );

        $widget->validate();

        if ($widget->hasErrors()) {
            throw new \RuntimeException(implode(' ', $widget->getErrors()));
        }

        return $widget->value;
    }

    private function prepareTemplate(Request $request, FileUpload $uploader, bool $allowLinebreak = false): BackendTemplate
    {
        $template = new BackendTemplate('be_csv_import');
        $template->formId = $this->getFormId($request);
        $template->backUrl = $this->getBackUrl($request);
        $template->fileMaxSize = $this->uploadSizeProvider->getMaximumUploadSize();
        $template->uploader = $uploader->generateMarkup();
        $template->separators = $this->getSeparators($allowLinebreak);
        $template->messages = Message::generate();

        // Backwards compatibility
        $template->backBT = $this->translator->trans('MSC.backBT', [], 'contao_default');
        $template->backBTTitle = $this->translator->trans('MSC.backBTTitle', [], 'contao_default');
        $template->separatorLabel = $this->translator->trans('MSC.separator.0', [], 'contao_default');
        $template->separatorHelp = $this->translator->trans('MSC.separator.1', [], 'contao_default');
        $template->sourceLabel = $this->translator->trans('MSC.source.0', [], 'contao_default');
        $template->sourceLabelHelp = $this->translator->trans('MSC.source.1', [], 'contao_default');

        return $template;
    }

    /**
     * Returns an array of data from the imported CSV files.
     *
     * @return array<string>
     */
    private function fetchData(FileUpload $uploader, string $separator, callable $callback): array
    {
        $data = [];
        $files = $this->getFiles($uploader);
        $delimiter = $this->getDelimiter($separator);

        foreach ($files as $file) {
            $fp = fopen($file, 'r');

            while (false !== ($row = fgetcsv($fp, 0, $delimiter, '"', ''))) {
                $data = $callback($data, $row);
            }
        }

        return $data;
    }

    private function getFormId(Request $request): string
    {
        return 'tl_csv_import_'.$request->query->get('key');
    }

    private function getBackUrl(Request $request): string
    {
        return UrlUtil::makeAbsolutePath($request, query: array_diff_key($request->query->all(), ['key' => true]));
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function getSeparators(bool $allowLinebreak = false): array
    {
        $separators = [
            self::SEPARATOR_COMMA => [
                'delimiter' => ',',
                'value' => self::SEPARATOR_COMMA,
                // Backwards compatibility
                'label' => $this->translator->trans('MSC.comma', [], 'contao_default'),
            ],
            self::SEPARATOR_SEMICOLON => [
                'delimiter' => ';',
                'value' => self::SEPARATOR_SEMICOLON,
                // Backwards compatibility
                'label' => $this->translator->trans('MSC.semicolon', [], 'contao_default'),
            ],
            self::SEPARATOR_TABULATOR => [
                'delimiter' => "\t",
                'value' => self::SEPARATOR_TABULATOR,
                // Backwards compatibility
                'label' => $this->translator->trans('MSC.tabulator', [], 'contao_default'),
            ],
        ];

        if ($allowLinebreak) {
            $separators[self::SEPARATOR_LINEBREAK] = [
                'delimiter' => "\n",
                'value' => self::SEPARATOR_LINEBREAK,
                'label' => $this->translator->trans('MSC.linebreak', [], 'contao_default'),
            ];
        }

        return $separators;
    }

    private function getDelimiter(string $separator): string
    {
        $separators = $this->getSeparators(true);

        if (!isset($separators[$separator])) {
            throw new \RuntimeException($this->translator->trans('MSC.separator.1', [], 'contao_default'));
        }

        return $separators[$separator]['delimiter'];
    }

    /**
     * Returns the uploaded files from a FileUpload instance.
     *
     * @return array<string>
     */
    private function getFiles(FileUpload $uploader): array
    {
        $files = $uploader->uploadTo('system/tmp');

        if (\count($files) < 1) {
            throw new \RuntimeException($this->translator->trans('ERR.all_fields', [], 'contao_default'));
        }

        foreach ($files as &$file) {
            $extension = Path::getExtension($file, true);

            if ('csv' !== $extension) {
                throw new \RuntimeException(\sprintf($this->translator->trans('ERR.filetype', [], 'contao_default'), $extension));
            }

            $file = Path::join($this->projectDir, $file);
        }

        return $files;
    }
}
