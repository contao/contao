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
use Contao\CoreBundle\File\Metadata;
use Contao\CoreBundle\File\MetadataBag;
use Contao\CoreBundle\File\TextTrack;
use Contao\CoreBundle\File\TextTrackType;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsInterface;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\ExtraMetadata;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Voter\BackendAccessVoter;
use Contao\CoreBundle\Security\Voter\FilesMetadataVoter;
use Contao\CoreBundle\Security\Voter\FilesystemMetadataVoter;
use Contao\CoreBundle\Tests\TestCase;
use Contao\Image\ImportantPart;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Strategy\PriorityStrategy;

class FilesMetadataVoterTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA'], $GLOBALS['BE_MOD']);

        parent::tearDown();
    }

    #[DataProvider('provideMetadata')]
    public function testRequiresPermissionForEachChangedField(string $field, ExtraMetadata $metadata): void
    {
        $decisions = $this->createDecisionManager($this->createDbafs());
        $update = new MetadataUpdate('files/image.jpg', new ExtraMetadata(), $metadata);
        $all = array_map(static fn ($name) => 'tl_files::'.$name, ['meta', 'importantPartX', 'importantPartY', 'importantPartWidth', 'importantPartHeight', 'textTrackLanguage', 'textTrackType']);

        foreach ([[], array_values(array_diff($all, ['tl_files::'.$field])), $all] as $index => $permissions) {
            $token = $this->createUserToken(['fop' => ['f2'], 'alexf' => $permissions]);

            $this->assertSame(2 === $index, $decisions->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $update));
        }
    }

    public static function provideMetadata(): iterable
    {
        yield 'meta' => ['meta', new ExtraMetadata(['localized' => new MetadataBag(['en' => new Metadata(['title' => 'Title'])])])];

        foreach (['X', 'Y', 'Width', 'Height'] as $coordinate) {
            yield 'importantPart'.$coordinate => ['importantPart'.$coordinate, new ExtraMetadata(['importantPart' => new ImportantPart(0.1, 0.2, 0.3, 0.4)])];
        }

        yield 'text track without type' => ['textTrackLanguage', new ExtraMetadata(['textTrack' => new TextTrack('en', null)])];

        foreach (['Language', 'Type'] as $field) {
            yield 'textTrack'.$field => ['textTrack'.$field, new ExtraMetadata(['textTrack' => new TextTrack('en', TextTrackType::captions)])];
        }
    }

    public function testSettingOnlyTheLanguageDoesNotRequirePermissionForAnUnchangedNullType(): void
    {
        $token = $this->createUserToken(['fop' => ['f2'], 'alexf' => ['tl_files::textTrackLanguage']]);
        $permission = [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA];
        $proposed = new ExtraMetadata(['textTrack' => new TextTrack('de', null)]);
        $current = new ExtraMetadata();
        $update = new MetadataUpdate('files/example.vtt', $current, $proposed);
        $decisions = $this->createDecisionManager($this->createDbafs(current: $current));

        $this->assertTrue($decisions->decide($token, $permission, $update));

        $current = new ExtraMetadata(['textTrack' => new TextTrack('en', TextTrackType::captions)]);
        $update = new MetadataUpdate('files/example.vtt', $current, $proposed);
        $decisions = $this->createDecisionManager($this->createDbafs(current: $current));

        $this->assertFalse($decisions->decide($token, $permission, $update));
    }

    public function testOnlyRequiresPermissionForTheChangedCoordinate(): void
    {
        $current = new ExtraMetadata(['importantPart' => new ImportantPart(0.1, 0.2, 0.3, 0.4)]);
        $decisions = $this->createDecisionManager($this->createDbafs(current: $current));
        $proposed = new ExtraMetadata(['importantPart' => new ImportantPart(0.2, 0.2, 0.3, 0.4)]);
        $update = new MetadataUpdate('files/image.jpg', $current, $proposed);
        $permission = [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA];

        $this->assertTrue($decisions->decide($this->createUserToken(['fop' => ['f2'], 'alexf' => ['tl_files::importantPartX']]), $permission, $update));
        $this->assertFalse($decisions->decide($this->createUserToken(['fop' => ['f2'], 'alexf' => ['tl_files::importantPartY']]), $permission, $update));
    }

    public function testMetadataFromAnotherStoreCannotMaskAChangeToAnExcludedField(): void
    {
        $decisions = $this->createDecisionManager($this->createDbafs());
        $merged = new ExtraMetadata(['importantPart' => new ImportantPart(0.1, 0.2, 0.3, 0.4)]);
        $update = new MetadataUpdate('files/image.jpg', $merged, clone $merged);
        $token = $this->createUserToken(['fop' => ['f2'], 'alexf' => []]);

        $this->assertFalse($decisions->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $update));
    }

    public function testRequiresTheFilesModuleEvenWithFieldPermission(): void
    {
        $GLOBALS['BE_MOD']['content']['files']['tables'] = ['tl_files'];
        $decisions = $this->createDecisionManager($this->createDbafs());
        $metadata = new ExtraMetadata(['localized' => new MetadataBag(['en' => new Metadata(['title' => 'Title'])])]);
        $update = new MetadataUpdate('files/image.jpg', new ExtraMetadata(), $metadata);
        $token = $this->createUserToken(['modules' => ['page'], 'fop' => ['f2'], 'alexf' => ['tl_files::meta']]);

        $this->assertFalse($decisions->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $update));
    }

    public function testRequiresTheFileOperationAndConfiguredTablePermissions(): void
    {
        $decisions = $this->createDecisionManager($this->createDbafs());
        $update = new MetadataUpdate('files/image.jpg', new ExtraMetadata(), new ExtraMetadata());
        $permission = [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA];

        $this->assertFalse($decisions->decide($this->createUserToken(['fop' => []]), $permission, $update));

        $GLOBALS['TL_DCA']['tl_files']['config']['permissions'] = ['update'];

        $this->assertFalse($decisions->decide($this->createUserToken(['fop' => ['f2'], 'cud' => []]), $permission, $update));
        $this->assertTrue($decisions->decide($this->createUserToken(['fop' => ['f2'], 'cud' => ['tl_files::update']]), $permission, $update));

        $GLOBALS['TL_DCA']['tl_files']['config']['notEditable'] = true;

        $this->assertFalse($decisions->decide($this->createUserToken(['isAdmin' => true]), $permission, $update));
    }

    public function testAllowsUnchangedExcludedFieldsAndUnexcludedFields(): void
    {
        $current = new ExtraMetadata(['localized' => new MetadataBag(['en' => new Metadata(['title' => 'Title'])])]);
        $token = $this->createUserToken(['fop' => ['f2'], 'alexf' => []]);
        $decisions = $this->createDecisionManager($this->createDbafs(current: $current));
        $permission = [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA];

        $this->assertTrue($decisions->decide($token, $permission, new MetadataUpdate('files/image.jpg', $current, clone $current)));

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['exclude'] = false;
        $metadata = new ExtraMetadata(['localized' => new MetadataBag([])]);

        $this->assertTrue($decisions->decide($token, $permission, new MetadataUpdate('files/image.jpg', $current, $metadata)));
    }

    public function testAllowsAdministrators(): void
    {
        $decisions = $this->createDecisionManager($this->createDbafs());
        $update = new MetadataUpdate('files/image.jpg', new ExtraMetadata(), new ExtraMetadata(['localized' => new MetadataBag([])]));

        $this->assertTrue($decisions->decide($this->createUserToken(['isAdmin' => true]), [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $update));
    }

    public function testLeavesOtherStorageToTheGenericVoter(): void
    {
        $token = $this->createUserToken(['fop' => [], 'alexf' => []]);
        $update = new MetadataUpdate('files/image.jpg', new ExtraMetadata(), new ExtraMetadata(['localized' => new MetadataBag([])]));

        foreach ([null, $this->createDbafs('custom_files'), $this->createStub(DbafsInterface::class)] as $dbafs) {
            $decisions = $this->createDecisionManager($dbafs);

            $this->assertTrue($decisions->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $update));
        }
    }

    public function testAbstainsWhenThePrefixMatchesButTheRecordIsMissing(): void
    {
        $dbafs = $this->createMock(Dbafs::class);
        $dbafs
            ->method('getTable')
            ->willReturn('tl_files')
        ;
        $dbafs
            ->expects($this->once())
            ->method('getRecord')
            ->with('image.jpg')
            ->willReturn(null)
        ;

        $token = $this->createUserToken(['fop' => []]);
        $update = new MetadataUpdate('files/image.jpg', new ExtraMetadata(), new ExtraMetadata());

        $this->assertTrue($this->createDecisionManager($dbafs)->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $update));
    }

    private function createUserToken(array $properties): TokenInterface
    {
        $properties += ['modules' => ['files']];

        $token = $this->createStub(TokenInterface::class);
        $token
            ->method('getUser')
            ->willReturn($this->createClassWithPropertiesStub(BackendUser::class, $properties))
        ;

        return $token;
    }

    private function createDbafs(string $table = 'tl_files', ExtraMetadata|null $current = null): Dbafs
    {
        $dbafs = $this->createStub(Dbafs::class);
        $dbafs
            ->method('getTable')
            ->willReturn($table)
        ;
        $dbafs
            ->method('getRecord')
            ->willReturn(new FilesystemItem(true, 'image.jpg', extraMetadata: $current))
        ;

        return $dbafs;
    }

    private function createDecisionManager(DbafsInterface|null $dbafs): AccessDecisionManager
    {
        foreach (['meta', 'importantPartX', 'importantPartY', 'importantPartWidth', 'importantPartHeight', 'textTrackLanguage', 'textTrackType'] as $field) {
            $GLOBALS['TL_DCA']['tl_files']['fields'][$field] = ['inputType' => 'text'];
        }

        $manager = new DbafsManager($this->createStub(EventDispatcherInterface::class));

        if ($dbafs) {
            $manager->register($dbafs, 'files');
        }

        $framework = $this->createContaoFrameworkStub([Controller::class => $this->createAdapterStub(['loadDataContainer'])]);
        $voters = new \ArrayObject();
        $decisions = new AccessDecisionManager($voters, new PriorityStrategy());

        $voters[] = new FilesMetadataVoter($manager, $decisions, $framework);
        $voters[] = new BackendAccessVoter($framework, $this->createStub(DcaHierarchy::class));
        $voters[] = new FilesystemMetadataVoter();

        return $decisions;
    }
}
