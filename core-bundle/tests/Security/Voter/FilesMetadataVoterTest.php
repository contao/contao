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
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Filesystem\MetadataFieldReference;
use Contao\CoreBundle\Security\Voter\BackendAccessVoter;
use Contao\CoreBundle\Security\Voter\FilesMetadataVoter;
use Contao\CoreBundle\Security\Voter\FilesPathVoter;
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

    public function testChecksMetaWizardPermission(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta'] = ['inputType' => 'metaWizard'];

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['alexf' => []], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => ['tl_files::meta']], field: 'title'));

        $GLOBALS['TL_DCA']['tl_files']['fields']['meta']['exclude'] = false;

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => []], field: 'title'));
    }

    public function testRequiresFileModuleOperationAndTableAccess(): void
    {
        $GLOBALS['BE_MOD'] = [];

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['filemounts' => ['files/other']]));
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

        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['alexf' => ['tl_files::importantPartX']], field: 'importantPart'));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => ['tl_files::importantPartX', 'tl_files::importantPartY']], field: 'importantPart'));
    }

    public function testChecksFieldPermissionsWithoutAnUpdate(): void
    {
        $GLOBALS['TL_DCA']['tl_files']['fields']['meta'] = ['inputType' => 'metaWizard'];

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['alexf' => ['tl_files::meta']], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['alexf' => []], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['fop' => []], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['filemounts' => ['files/other'], 'alexf' => ['tl_files::meta']], field: 'title'));
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([], field: 'location'));
    }

    public function testAbstainsForOtherFilesystems(): void
    {
        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote([], identity: 'photos'));
    }

    private function vote(array $properties, string $identity = 'files', string|null $field = null): int
    {
        $user = $this->createClassWithPropertiesStub(BackendUser::class, ['modules' => ['files'], 'fop' => ['f2'], 'filemounts' => ['files'], ...$properties]);

        $token = $this->createStub(TokenInterface::class);
        $token
            ->method('getUser')
            ->willReturn($user)
        ;

        $files = $this->createConfiguredAdapterStub(['getMetaFields' => ['title', 'alt']]);
        $framework = $this->createContaoFrameworkStub([Controller::class => $this->createConfiguredAdapterStub(['loadDataContainer' => null]), FilesModel::class => $files]);
        $backendVoter = new BackendAccessVoter($framework, $this->createStub(DcaHierarchy::class));
        $voters = new \ArrayObject([$backendVoter]);
        $manager = new AccessDecisionManager($voters);
        $voters[] = new FilesPathVoter($manager, 'files');
        $voter = new FilesMetadataVoter($manager, $framework);
        $voters[] = $voter;

        $reference = new PathReference($identity, 'a.jpg');

        if (null !== $field) {
            return $voter->vote($token, new MetadataFieldReference($reference, $field), [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD]);
        }

        return $voter->vote($token, $reference, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA]);
    }
}
