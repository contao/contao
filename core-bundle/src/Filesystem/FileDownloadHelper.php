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

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\CoreBundle\Filesystem\PublicUri\TemporaryAccessOption;
use Contao\CoreBundle\Filesystem\Reference\FilesystemReference;
use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\StringUtil;
use Nyholm\Psr7\Uri;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;

/**
 * Signs temporary download URLs and serves them through the originating view. The
 * signature covers the scope, the view name hash and the path relative to its root.
 *
 * @internal
 */
class FileDownloadHelper
{
    /**
     * @deprecated can be removed as soon as the deprecated methods are removed
     */
    private const PARAM_PATH = 'p';

    private const PARAM_VIEW = 'v';

    private const PARAM_CONTEXT = 'ctx';

    private const PARAM_DISPOSITION = 'd';

    private const PARAM_FILE_NAME = 'f';

    private const TOKEN_PARAM = 't';

    public function __construct(
        private readonly UriSigner $signer,
        private readonly RouterInterface $router,
        private readonly Security $security,
        private readonly VirtualFilesystemRegistry $filesystems,
        private readonly ScopeMatcher $scopeMatcher,
    ) {
    }

    /**
     * Generate a signed file URL that a browser will display inline.
     *
     * You can optionally provide an array of $context, that will also be incorporated
     * into the URL.
     *
     * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7;
     *             use "generateUrl()" instead.
     */
    public function generateInlineUrl(string $url, string $path, array|null $context = null): string
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using "%s()" is deprecated and will no longer work in Contao 7. Use "generateUrl()" instead.', __METHOD__);

        return $this->generate($url, [
            self::PARAM_PATH => $path,
            self::PARAM_CONTEXT => null !== $context ? serialize($context) : null,
        ]);
    }

    /**
     * Generate a signed file URL that a browser will download.
     */
    public function generateUrl(FilesystemReference $reference, TemporaryAccessOption $temporaryAccessOption, string|null $fileName = null, string $disposition = HeaderUtils::DISPOSITION_INLINE): string|null
    {
        if (!\in_array($disposition, [HeaderUtils::DISPOSITION_ATTACHMENT, HeaderUtils::DISPOSITION_INLINE], true)) {
            throw new \InvalidArgumentException(\sprintf('The disposition must be either "%s" or "%s".', HeaderUtils::DISPOSITION_ATTACHMENT, HeaderUtils::DISPOSITION_INLINE));
        }

        // Only registered filesystem views can be resolved again when the signed
        // URL is requested.
        if (null === ($viewHash = $this->filesystems->getNameHash($reference->filesystem))) {
            return null;
        }

        $parameters = [
            // The download must use the same firewall to restore the issuing user's token.
            '_scope' => $this->scopeMatcher->isBackendRequest() ? ContaoCoreBundle::SCOPE_BACKEND : ContaoCoreBundle::SCOPE_FRONTEND,
            'path' => \is_string($reference->location) ? $reference->location : $reference->filesystem->resolveUuid($reference->location),
            self::PARAM_VIEW => $viewHash,
            self::PARAM_DISPOSITION => $disposition,
            self::PARAM_CONTEXT => $temporaryAccessOption->getContentHash(),
        ];

        if (null !== $fileName) {
            // Call makeDisposition() here to check if the file name is valid
            HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $fileName);

            $parameters[self::PARAM_FILE_NAME] = $fileName;
        }

        // When user is logged in, ensure the URL is private
        $tokenHash = $this->getSecurityTokenHash();

        if (null !== $tokenHash) {
            $parameters[self::TOKEN_PARAM] = $tokenHash;
        }

        $url = $this->router->generate('contao_file_download', $parameters, UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->signer->sign($url, new \DateInterval('PT'.$temporaryAccessOption->getTtl().'S'));
    }

    /**
     * Generate a signed file URL that a browser will download.
     *
     * You can optionally provide an array of $context, that will also be incorporated
     * into the URL.
     *
     * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7;
     *             use "generateUrl()" instead.
     */
    public function generateDownloadUrl(string $url, string $path, string|null $fileName = null, array|null $context = null): string
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using "%s()" is deprecated and will no longer work in Contao 7. Use "generateUrl()" instead.', __METHOD__);

        if (null !== $fileName) {
            // Call makeDisposition() here to check if the file name is valid
            HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $fileName, 'f');
        }

        return $this->generate($url, [
            self::PARAM_PATH => $path,
            self::PARAM_DISPOSITION => HeaderUtils::DISPOSITION_ATTACHMENT,
            self::PARAM_FILE_NAME => $fileName,
            self::PARAM_CONTEXT => null !== $context ? serialize($context) : null,
        ]);
    }

    public function handleRequest(Request $request, string $path): Response
    {
        if ($error = $this->validateRequest($request)) {
            return $error;
        }

        if (!$storage = $this->filesystems->getByNameHash($request->query->getString(self::PARAM_VIEW))) {
            return new Response('The requested resource does not exist.', Response::HTTP_NOT_FOUND);
        }

        $file = $storage->get($path, VirtualFilesystemInterface::BYPASS_DBAFS);

        if (!$file || !$file->isFile()) {
            return new Response('The requested resource does not exist.', Response::HTTP_NOT_FOUND);
        }

        return $this->generateResponse($storage->readStream($path), $request, $file);
    }

    /**
     * @internal remove in Contao 7 together with the legacy route
     */
    public function handleLegacyRequest(Request $request, string $path, MountManager $mountManager): Response
    {
        if ($error = $this->validateRequest($request)) {
            return $error;
        }

        if (!$file = $mountManager->get($path)) {
            return new Response('The requested resource does not exist.', Response::HTTP_NOT_FOUND);
        }

        return $this->generateResponse($mountManager->readStream($path), $request, $file);
    }

    /**
     * Check whether the request targets a file URL generated by this helper.
     */
    public function isDownloadRequest(Request $request): bool
    {
        return $request->query->has('_hash') && $request->query->has(self::PARAM_PATH);
    }

    /**
     * Handle download request and stream file contents.
     *
     * If you need to add custom logic, you can implement the $onProcess closure that
     * gets called with a FilesystemItem object and the context defined when
     * generating the URL. You can shortcut operation by returning your own response
     * there, otherwise return null.
     *
     * @param (\Closure(FilesystemItem, array): (Response|null))|null $onProcess
     *
     * @deprecated Deprecated since Contao 6.0, to be removed in Contao 7;
     *             use "handleRequest()" instead.
     */
    public function handle(Request $request, VirtualFilesystemInterface $storage, \Closure|null $onProcess = null): Response
    {
        trigger_deprecation('contao/core-bundle', '6.0', 'Using "%s()" is deprecated and will no longer work in Contao 7. Use "handleRequest()" instead.', __METHOD__);

        if (!$this->signer->checkRequest($request)) {
            return new Response('The provided file URL is not valid.', Response::HTTP_FORBIDDEN);
        }

        if (!$file = $this->getFile($request, $storage)) {
            return new Response('The requested resource does not exist.', Response::HTTP_NOT_FOUND);
        }

        if ($onProcess) {
            $context = StringUtil::deserialize($request->query->get(self::PARAM_CONTEXT, ''), true);
            $response = $onProcess($file, $context);

            if ($response instanceof Response) {
                return $response;
            }
        }

        return $this->generateResponse($storage->readStream($file->getPath()), $request, $file);
    }

    private function validateRequest(Request $request): Response|null
    {
        if (!$this->signer->checkRequest($request)) {
            return new Response('The provided file URL is not valid.', Response::HTTP_FORBIDDEN);
        }

        if ($this->getSecurityTokenHash() !== $request->query->get(self::TOKEN_PARAM)) {
            return new Response('The provided token is not valid.', Response::HTTP_FORBIDDEN);
        }

        return null;
    }

    private function getSecurityTokenHash(): string|null
    {
        if (!$token = $this->security->getToken()) {
            return null;
        }

        return hash('xxh3', serialize($token));
    }

    /**
     * @param resource $stream
     */
    private function generateResponse($stream, Request $request, FilesystemItem $file): Response
    {
        $metadata = stream_get_meta_data($stream);

        // Reopen local files for range requests and sendfile. PHP cannot detect attached
        // filters, so readStream() must expose only equivalent files.
        if ('STDIO' === $metadata['stream_type'] && 'plainfile' === $metadata['wrapper_type'] && Path::isAbsolute($localPath = $metadata['uri'])) {
            $response = new BinaryFileResponse($localPath);
        } else {
            $response = new StreamedResponse(
                static function () use ($stream): void {
                    stream_copy_to_stream($stream, fopen('php://output', 'w'));
                },
            );
        }

        $this->addContentTypeHeader($response, $file);
        $this->addContentDispositionHeader($response, $request, $file);

        return $response;
    }

    private function generate(string $url, array $params): string
    {
        $uri = new Uri($url);
        parse_str($uri->getQuery(), $existingParams);

        // Unset the default uri_signer parameters (#7989) and the parameters of a
        // previous download URL, in case the current URL is a download URL itself
        unset(
            $existingParams['_hash'],
            $existingParams['_expiration'],
            $existingParams[self::PARAM_PATH],
            $existingParams[self::PARAM_CONTEXT],
            $existingParams[self::PARAM_DISPOSITION],
            $existingParams[self::PARAM_FILE_NAME],
        );

        $params = [...$existingParams, ...array_filter($params)];

        return $this->signer->sign((string) $uri->withQuery(http_build_query($params)));
    }

    private function getFile(Request $request, VirtualFilesystemInterface $storage): FilesystemItem|null
    {
        $path = $request->query->get(self::PARAM_PATH, '');

        try {
            $file = $storage->get($path, VirtualFilesystemInterface::BYPASS_DBAFS);
        } catch (VirtualFilesystemException) {
            return null;
        }

        return $file;
    }

    private function addContentTypeHeader(Response $response, FilesystemItem $file): void
    {
        $response->headers->set('Content-Type', $file->getMimeType('application/octet-stream'));
    }

    private function addContentDispositionHeader(Response $response, Request $request, FilesystemItem $file): void
    {
        if (null === ($dispositionType = $request->query->get(self::PARAM_DISPOSITION))) {
            return;
        }

        $fileName = $request->query->get(self::PARAM_FILE_NAME, basename($file->getPath()));
        $fileNameFallback = mb_convert_encoding($fileName, 'UTF-8', 'ASCII');
        $disposition = HeaderUtils::makeDisposition($dispositionType, $fileName, $fileNameFallback);

        $response->headers->set('Content-Disposition', $disposition);
    }
}
