<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Security\Voter;

use Contao\BackendUser;
use Contao\Controller;
use Contao\CoreBundle\DataContainer\DcaHierarchy;
use Contao\CoreBundle\Filesystem\Dbafs\Metadata\MetadataChangeSet;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Filesystem\MetadataFieldReference;
use Contao\CoreBundle\Security\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Security\Voter\BackendAccessVoter;
use Contao\CoreBundle\Security\Voter\FilesMetadataVoter;
use Contao\CoreBundle\Tests\TestCase;
use Contao\FilesModel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class FilesMetadataVoterTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['BE_MOD']);

        parent::tearDown();
    }

    public function testChecksExcludedFieldsForDeletedTranslations(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta'] = ['inputType' => 'metaWizard'];

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['alexf' => []]));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => ['tl_files::meta']]));

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['exclude'] = false;

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => []]));
    }

    public function testRequiresFileModuleOperationAndTableAccess(): void
    {
        $GLOBALS['BE_MOD'] = [];

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['modules' => []]));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['fop' => []]));

        $GLOBALS['TL_DCA']['tl_files']['config']['permissions'] = ['update'];

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['cud' => []]));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['cud' => ['tl_files::update']]));

        $GLOBALS['TL_DCA']['tl_files']['config']['notEditable'] = true;

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['isAdmin' => true]));
    }

    public function testChecksAllDcaFieldsMappedToTheChangedKey(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields'] = [
            'importantPartX' => ['inputType' => 'text'],
            'importantPartY' => ['inputType' => 'text'],
            'meta' => ['inputType' => 'metaWizard'],
        ];

        $before = new ExtraMetadata(['importantPart' => 'old'])->withLocalized('title', 'en', 'Title');
        $changes = new MetadataChangeSet($before, $before->with('importantPart', 'new'));

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['alexf' => ['tl_files::importantPartX']], $changes));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => ['tl_files::importantPartX', 'tl_files::importantPartY']], $changes));
    }

    public function testChecksFieldPermissionsWithoutAnUpdate(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta'] = ['inputType' => 'metaWizard'];

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => ['tl_files::meta']], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['alexf' => []], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['fop' => []], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([], field: 'location'));
    }

    public function testRequiresAnExtensionGrantForEachDistinctCustomField(): void
    {
        $after = new ExtraMetadata()->withLocalized('location', 'en', 'Munich')->withLocalized('location', 'de', 'München');
        $changes = new MetadataChangeSet(new ExtraMetadata(), $after);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote([], $changes));

        $extension = $this->createMock(VoterInterface::class);
        $extension
            ->expects($this->once())
            ->method('vote')
            ->with($this->anything(), new MetadataFieldReference(new PathReference('files', 'a.jpg'), 'location'), [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD])
            ->willReturn(VoterInterface::ACCESS_GRANTED)
        ;

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([], $changes, extension: $extension));
    }

    public function testAbstainsForOtherFilesystems(): void
    {
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([], identity: 'photos'));
    }

    private function vote(array $properties, MetadataChangeSet|null $changes = null, string $identity = 'files', string|null $field = null, VoterInterface|null $extension = null): int
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['modules' => ['files'], 'fop' => ['f2'], ...$properties]);

        $token = $this->createStub(TokenInterface::class);
        $token
            ->method('getUser')
            ->willReturn($user)
        ;

        $changes ??= new MetadataChangeSet(new ExtraMetadata()->withLocalized('title', 'en', 'Title'), new ExtraMetadata());
        $files = $this->createConfiguredAdapterStub(['getMetaFields' => ['title', 'alt']]);
        $framework = $this->createContaoFrameworkStub([Controller::class => $this->createConfiguredAdapterStub(['loadDataContainer' => null]), FilesModel::class => $files]);
        $backendVoter = new BackendAccessVoter($framework, $this->createStub(DcaHierarchy::class));
        $voters = new \ArrayObject([$backendVoter]);
        $voter = new FilesMetadataVoter(new AccessDecisionManager($voters), $framework);
        $voters[] = $voter;

        if ($extension) {
            $voters[] = $extension;
        }

        $reference = new PathReference($identity, 'a.jpg');

        if (null !== $field) {
            return $voter->vote($token, new MetadataFieldReference($reference, $field), [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD]);
        }

        $update = new MetadataUpdate($reference, $changes);

        return $voter->vote($token, $update, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA]);
    }
}
