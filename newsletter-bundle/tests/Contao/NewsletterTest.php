<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\NewsletterBundle\Tests\Contao;

use Contao\CoreBundle\Routing\ScopeMatcher;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\Database;
use Contao\Database\Result;
use Contao\Database\Statement;
use Contao\DC_Table;
use Contao\FrontendUser;
use Contao\Module;
use Contao\Newsletter;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class NewsletterTest extends ContaoTestCase
{
    private const TIME = 1142164800;

    /**
     * @var list<array{0: string, 1: array}>
     */
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();

        ClockMock::register(Newsletter::class);
        ClockMock::withClockMock(self::TIME);
    }

    protected function tearDown(): void
    {
        ClockMock::withClockMock(false);

        $this->resetStaticProperties([System::class, Database::class, FrontendUser::class]);

        parent::tearDown();
    }

    public function testSynchronizesSubscriptionsForANewMember(): void
    {
        // The record has already been created but the e-mail address has not been saved yet
        $record = ['id' => 42, 'email' => '', 'disable' => 0, 'newsletter' => null];

        $this->mockDatabase([
            'SELECT * FROM tl_member WHERE id=?' => [$record],
            'SELECT id FROM tl_newsletter_channel' => [['id' => 17]],
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?' => [['count' => 0]],
        ]);

        // The "email" field comes before the "newsletter" field in the palette
        $dataContainer = $this->createDataContainer($record, ['email' => 'member@example.org']);
        $subscriptions = serialize(['17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $dataContainer));

        $this->assertSame(
            [
                ['SELECT * FROM tl_member WHERE id=?', [42]],
                ['SELECT id FROM tl_newsletter_channel', []],
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?', [17, 'member@example.org']],
                ['INSERT INTO tl_newsletter_recipients SET pid=?, tstamp='.self::TIME.', email=?, active=?, addedOn=?', [17, 'member@example.org', 1, '']],
            ],
            $this->queries,
        );
    }

    public function testDoesNotSynchronizeANewMemberWithoutEmail(): void
    {
        $record = ['id' => 42, 'email' => '', 'disable' => 0, 'newsletter' => null];

        $this->mockDatabase([
            'SELECT * FROM tl_member WHERE id=?' => [$record],
        ]);

        $dataContainer = $this->createDataContainer($record);
        $subscriptions = serialize(['17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $dataContainer));
        $this->assertSame([['SELECT * FROM tl_member WHERE id=?', [42]]], $this->queries);
    }

    public function testSynchronizesSubscriptionsWithTheStoredEmailOfAnExistingMember(): void
    {
        $record = ['id' => 42, 'email' => 'old@example.org', 'disable' => 1, 'newsletter' => serialize(['17'])];

        $this->mockDatabase([
            'SELECT * FROM tl_member WHERE id=?' => [$record],
            'SELECT id FROM tl_newsletter_channel' => [['id' => 17], ['id' => 18]],
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?' => [['count' => 0]],
        ]);

        // The recipient address is updated by the onbeforesubmit_callback
        $dataContainer = $this->createDataContainer($record, ['email' => 'new@example.org']);

        // The value has not changed but has to be synchronized anyway in the back end
        $subscriptions = serialize(['17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $dataContainer));

        $this->assertSame(
            [
                ['SELECT * FROM tl_member WHERE id=?', [42]],
                ['SELECT id FROM tl_newsletter_channel', []],
                ['DELETE FROM tl_newsletter_recipients WHERE pid IN(18) AND email=?', ['old@example.org']],
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?', [17, 'old@example.org']],
                ['INSERT INTO tl_newsletter_recipients SET pid=?, tstamp='.self::TIME.', email=?, active=?, addedOn=?', [17, 'old@example.org', 0, '']],
            ],
            $this->queries,
        );
    }

    public function testDoesNotAddARecipientThatAlreadyExists(): void
    {
        $record = ['id' => 42, 'email' => 'member@example.org', 'disable' => 0, 'newsletter' => serialize(['17'])];

        $this->mockDatabase([
            'SELECT * FROM tl_member WHERE id=?' => [$record],
            'SELECT id FROM tl_newsletter_channel' => [['id' => 17]],
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?' => [['count' => 1]],
        ]);

        $dataContainer = $this->createDataContainer($record);
        $subscriptions = serialize(['17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $dataContainer));

        $this->assertSame(
            [
                ['SELECT * FROM tl_member WHERE id=?', [42]],
                ['SELECT id FROM tl_newsletter_channel', []],
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?', [17, 'member@example.org']],
            ],
            $this->queries,
        );
    }

    public function testDeletesAllRecipientsIfNoNewsletterIsSelected(): void
    {
        $record = ['id' => 42, 'email' => 'member@example.org', 'disable' => 0, 'newsletter' => serialize(['17', '18'])];

        $this->mockDatabase([
            'SELECT * FROM tl_member WHERE id=?' => [$record],
            'SELECT id FROM tl_newsletter_channel' => [['id' => 17], ['id' => 18]],
        ]);

        $dataContainer = $this->createDataContainer($record);

        $this->assertSame(serialize([]), $this->createNewsletter()->synchronize('', $dataContainer));

        $this->assertSame(
            [
                ['SELECT * FROM tl_member WHERE id=?', [42]],
                ['SELECT id FROM tl_newsletter_channel', []],
                ['DELETE FROM tl_newsletter_recipients WHERE pid IN(17,18) AND email=?', ['member@example.org']],
            ],
            $this->queries,
        );
    }

    public function testSkipsInvalidNewsletterIds(): void
    {
        $record = ['id' => 42, 'email' => 'member@example.org', 'disable' => 0, 'newsletter' => null];

        $this->mockDatabase([
            'SELECT * FROM tl_member WHERE id=?' => [$record],
            'SELECT id FROM tl_newsletter_channel' => [['id' => 17]],
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?' => [['count' => 0]],
        ]);

        $dataContainer = $this->createDataContainer($record);
        $subscriptions = serialize(['0', '', '17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $dataContainer));

        $this->assertSame(
            [
                ['SELECT * FROM tl_member WHERE id=?', [42]],
                ['SELECT id FROM tl_newsletter_channel', []],
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?', [17, 'member@example.org']],
                ['INSERT INTO tl_newsletter_recipients SET pid=?, tstamp='.self::TIME.', email=?, active=?, addedOn=?', [17, 'member@example.org', 1, '']],
            ],
            $this->queries,
        );
    }

    public function testDoesNotSynchronizeIfThereIsNoUser(): void
    {
        $this->mockDatabase();

        $subscriptions = serialize(['17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, null));
        $this->assertSame([], $this->queries);
    }

    public function testDoesNotSynchronizeIfTheMemberDoesNotExist(): void
    {
        $this->mockDatabase();

        $dataContainer = $this->createDataContainer(null);
        $subscriptions = serialize(['17']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $dataContainer));
        $this->assertSame([['SELECT * FROM tl_member WHERE id=?', [42]]], $this->queries);
    }

    public function testSynchronizesChangedSubscriptionsInTheFrontEnd(): void
    {
        $this->mockDatabase([
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?' => [['count' => 0]],
        ]);

        $user = $this->mockClassWithProperties(FrontendUser::class, ['email' => 'member@example.org', 'disable' => 1, 'newsletter' => serialize(['17'])]);
        $module = $this->mockClassWithProperties(Module::class, ['newsletters' => serialize(['17', '18'])]);
        $subscriptions = serialize(['18']);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $user, $module));

        $this->assertSame(
            [
                ['DELETE FROM tl_newsletter_recipients WHERE pid IN(17) AND email=?', ['member@example.org']],
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE pid=? AND email=?', [18, 'member@example.org']],
                ['INSERT INTO tl_newsletter_recipients SET pid=?, tstamp='.self::TIME.', email=?, active=?, addedOn=?', [18, 'member@example.org', 0, self::TIME]],
            ],
            $this->queries,
        );
    }

    public function testDoesNotSynchronizeUnchangedSubscriptionsInTheFrontEnd(): void
    {
        $this->mockDatabase();

        $subscriptions = serialize(['17']);
        $user = $this->mockClassWithProperties(FrontendUser::class, ['email' => 'member@example.org', 'disable' => 0, 'newsletter' => $subscriptions]);

        $this->assertSame($subscriptions, $this->createNewsletter()->synchronize($subscriptions, $user));
        $this->assertSame([], $this->queries);
    }

    public function testUsesTheSubmittedEmailWhenTogglingVisibilityForANewMember(): void
    {
        $this->mockDatabase([
            'SELECT email FROM tl_member WHERE id=?' => [['email' => '']],
        ]);

        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => ''], ['email' => 'member@example.org']);

        $this->assertTrue($this->createNewsletter()->onToggleVisibility(true, $dataContainer));

        $this->assertSame(
            [
                ['SELECT email FROM tl_member WHERE id=?', [42]],
                ['UPDATE tl_newsletter_recipients SET tstamp=?, active=? WHERE email=?', [self::TIME, 0, 'member@example.org']],
            ],
            $this->queries,
        );
    }

    public function testUsesTheStoredEmailWhenTogglingVisibilityForAnExistingMember(): void
    {
        $this->mockDatabase([
            'SELECT email FROM tl_member WHERE id=?' => [['email' => 'old@example.org']],
        ]);

        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'old@example.org'], ['email' => 'new@example.org']);

        $this->assertFalse($this->createNewsletter()->onToggleVisibility(false, $dataContainer));

        $this->assertSame(
            [
                ['SELECT email FROM tl_member WHERE id=?', [42]],
                ['UPDATE tl_newsletter_recipients SET tstamp=?, active=? WHERE email=?', [self::TIME, 1, 'old@example.org']],
            ],
            $this->queries,
        );
    }

    public function testDoesNotToggleVisibilityWithoutEmail(): void
    {
        $this->mockDatabase([
            'SELECT email FROM tl_member WHERE id=?' => [['email' => '']],
        ]);

        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => '']);

        $this->assertTrue($this->createNewsletter()->onToggleVisibility(true, $dataContainer));
        $this->assertSame([['SELECT email FROM tl_member WHERE id=?', [42]]], $this->queries);
    }

    public function testDoesNotToggleVisibilityWithoutId(): void
    {
        $this->mockDatabase();

        $dataContainer = $this->createDataContainer(null, [], 0);

        $this->assertTrue($this->createNewsletter()->onToggleVisibility(true, $dataContainer));
        $this->assertSame([], $this->queries);
    }

    public function testDoesNotToggleVisibilityIfTheMemberDoesNotExist(): void
    {
        $this->mockDatabase();

        $dataContainer = $this->createDataContainer(null);

        $this->assertTrue($this->createNewsletter()->onToggleVisibility(true, $dataContainer));
        $this->assertSame([['SELECT email FROM tl_member WHERE id=?', [42]]], $this->queries);
    }

    public function testLoadsTheSubscriptionsFromTheRecipientsTable(): void
    {
        $this->mockDatabase([
            'SELECT pid FROM tl_newsletter_recipients WHERE email=?' => [['pid' => 17], ['pid' => 18]],
        ]);

        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'member@example.org']);
        $newsletter = $this->createNewsletter();

        // Regular mode
        $this->assertSame(serialize(['17', '18']), $newsletter->loadSubscriptions(serialize(['19']), $dataContainer));

        // "Override all" mode
        $this->assertSame(['17', '18'], $newsletter->loadSubscriptions(['19'], $dataContainer));

        $this->assertSame(
            [
                ['SELECT pid FROM tl_newsletter_recipients WHERE email=?', ['member@example.org']],
                ['SELECT pid FROM tl_newsletter_recipients WHERE email=?', ['member@example.org']],
            ],
            $this->queries,
        );
    }

    public function testLoadsAnEmptyValueIfThereAreNoSubscriptions(): void
    {
        $this->mockDatabase();

        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'member@example.org']);

        $this->assertSame('', $this->createNewsletter()->loadSubscriptions(serialize(['17']), $dataContainer));
    }

    public function testDoesNotLoadTheSubscriptionsInTheFrontEndOrWithoutEmail(): void
    {
        $this->mockDatabase();

        $newsletter = $this->createNewsletter();
        $subscriptions = serialize(['17']);

        $user = $this->mockClassWithProperties(FrontendUser::class, ['email' => 'member@example.org']);

        $this->assertSame($subscriptions, $newsletter->loadSubscriptions($subscriptions, $user));
        $this->assertSame($subscriptions, $newsletter->loadSubscriptions($subscriptions, $this->createDataContainer(['id' => 42, 'email' => ''])));
        $this->assertSame([], $this->queries);
    }

    public function testDoesNotUpdateTheRecipientAddressIfTheEmailHasNotChanged(): void
    {
        $this->mockDatabase();
        $this->mockSecurity(null);

        $values = ['email' => 'member@example.org', 'tstamp' => 123];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'member@example.org']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));
        $this->assertSame([], $this->queries);
    }

    public function testDoesNotUpdateTheRecipientAddressOfANewMember(): void
    {
        $this->mockDatabase();
        $this->mockSecurity(null);

        $values = ['email' => 'member@example.org', 'tstamp' => 123];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => '']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));
        $this->assertSame([], $this->queries);
    }

    public function testDoesNotUpdateTheRecipientAddressIfTheEmailHasNotBeenSubmitted(): void
    {
        $this->mockDatabase();
        $this->mockSecurity(null);

        // E.g. "edit multiple" mode without the "email" field
        $values = ['disable' => 1, 'tstamp' => 123];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'member@example.org']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));
        $this->assertSame([], $this->queries);
    }

    public function testDoesNotUpdateTheRecipientAddressWithoutPermission(): void
    {
        $this->mockDatabase();
        $this->mockSecurity(false);

        $values = ['email' => 'new@example.org'];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'old@example.org']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));
        $this->assertSame([], $this->queries);
    }

    public function testUpdatesTheRecipientAddressIfOnlyTheCaseHasChanged(): void
    {
        $this->mockDatabase();
        $this->mockSecurity(true);

        $values = ['email' => 'Member@Example.org'];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'member@example.org']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));

        $this->assertSame(
            [['UPDATE tl_newsletter_recipients SET email=? WHERE email=?', ['Member@Example.org', 'member@example.org']]],
            $this->queries,
        );
    }

    public function testDeletesTheOldSubscriptionsIfTheNewAddressAlreadyExists(): void
    {
        $this->mockDatabase([
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE email=?' => [['count' => 1]],
        ]);

        $this->mockSecurity(true);

        $values = ['email' => 'new@example.org'];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'old@example.org']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));

        $this->assertSame(
            [
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE email=?', ['new@example.org']],
                ['DELETE FROM tl_newsletter_recipients WHERE email=?', ['old@example.org']],
            ],
            $this->queries,
        );
    }

    public function testUpdatesTheRecipientAddressIfTheNewAddressDoesNotExist(): void
    {
        $this->mockDatabase([
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE email=?' => [['count' => 0]],
        ]);

        $this->mockSecurity(true);

        $values = ['email' => 'new@example.org'];
        $dataContainer = $this->createDataContainer(['id' => 42, 'email' => 'old@example.org']);

        $this->assertSame($values, $this->createNewsletter()->updateRecipientAddress($values, $dataContainer));

        $this->assertSame(
            [
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE email=?', ['new@example.org']],
                ['UPDATE tl_newsletter_recipients SET email=? WHERE email=?', ['new@example.org', 'old@example.org']],
            ],
            $this->queries,
        );
    }

    public function testDoesNotUpdateTheRecipientAddressWhenUpdatingTheAccountInTheBackEnd(): void
    {
        $this->mockDatabase([
            'SELECT email, disable FROM tl_member WHERE id=?' => [['email' => 'old@example.org', 'disable' => '']],
            'SELECT pid FROM tl_newsletter_recipients WHERE email=?' => [['pid' => 17]],
        ]);

        // The recipient address is updated by the onbeforesubmit_callback
        $this->mockRequest(false, '/contao?do=member&act=edit&id=42', ['email' => 'new@example.org']);

        $this->createNewsletter()->updateAccount();

        $this->assertSame(
            [
                ['SELECT email, disable FROM tl_member WHERE id=?', ['42']],
                ['SELECT pid FROM tl_newsletter_recipients WHERE email=?', ['old@example.org']],
                ['UPDATE tl_member SET newsletter=? WHERE id=?', [serialize([17]), '42']],
            ],
            $this->queries,
        );
    }

    public function testUpdatesTheRecipientAddressWhenUpdatingTheAccountInTheFrontEnd(): void
    {
        $this->mockDatabase([
            'SELECT email, disable FROM tl_member WHERE id=?' => [['email' => 'old@example.org', 'disable' => '']],
            'SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE email=?' => [['count' => 0]],
            'SELECT pid FROM tl_newsletter_recipients WHERE email=?' => [['pid' => 17]],
        ]);

        $this->mockRequest(true, '/account', ['email' => 'new@example.org']);

        $user = $this->mockClassWithProperties(FrontendUser::class, ['id' => 42]);

        $property = (new \ReflectionClass(FrontendUser::class))->getProperty('objInstance');
        $property->setValue(null, $user);

        $this->createNewsletter()->updateAccount();

        $this->assertSame(
            [
                ['SELECT email, disable FROM tl_member WHERE id=?', [42]],
                ['SELECT COUNT(*) AS count FROM tl_newsletter_recipients WHERE email=?', ['new@example.org']],
                ['UPDATE tl_newsletter_recipients SET email=? WHERE email=?', ['new@example.org', 'old@example.org']],
                ['SELECT pid FROM tl_newsletter_recipients WHERE email=?', ['new@example.org']],
                ['UPDATE tl_member SET newsletter=? WHERE id=?', [serialize([17]), 42]],
            ],
            $this->queries,
        );

        $this->assertSame(serialize([17]), $user->__get('newsletter'));
    }

    /**
     * Mocks the database and records all executed queries. The results are looked up
     * by query; unknown queries return an empty result.
     *
     * @param array<string, list<array<string, mixed>>> $results
     */
    private function mockDatabase(array $results = []): void
    {
        $record = function (string $query, array $args) use ($results): Result {
            $this->queries[] = [$query, $args];

            return new Result($results[$query] ?? [], $query);
        };

        $database = $this->createMock(Database::class);
        $database
            ->method('prepare')
            ->willReturnCallback(
                function (string $query) use ($record): Statement {
                    $statement = $this->createMock(Statement::class);
                    $statement
                        ->method('limit')
                        ->willReturnSelf()
                    ;

                    $statement
                        ->method('execute')
                        ->willReturnCallback(static fn (...$args): Result => $record($query, $args))
                    ;

                    return $statement;
                },
            )
        ;

        $database
            ->method('query')
            ->willReturnCallback(static fn (string $query): Result => $record($query, []))
        ;

        $property = (new \ReflectionClass(Database::class))->getProperty('objInstance');
        $property->setValue(null, $database);
    }

    /**
     * @param bool|null $granted Null if the permission must not be checked
     */
    private function mockSecurity(bool|null $granted): void
    {
        $security = $this->createMock(Security::class);

        if (null === $granted) {
            $security
                ->expects($this->never())
                ->method('isGranted')
            ;
        } else {
            $security
                ->expects($this->once())
                ->method('isGranted')
                ->with(ContaoCorePermissions::DC_PREFIX.'tl_member', $this->isInstanceOf(UpdateAction::class))
                ->willReturn($granted)
            ;
        }

        $container = new ContainerBuilder();
        $container->set('security.helper', $security);

        System::setContainer($container);
    }

    private function mockRequest(bool $isFrontend, string $uri, array $post): void
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create($uri, 'POST', $post));

        $scopeMatcher = $this->createMock(ScopeMatcher::class);
        $scopeMatcher
            ->method('isFrontendRequest')
            ->willReturn($isFrontend)
        ;

        $scopeMatcher
            ->method('isBackendRequest')
            ->willReturn(!$isFrontend)
        ;

        $container = new ContainerBuilder();
        $container->set('request_stack', $requestStack);
        $container->set('contao.routing.scope_matcher', $scopeMatcher);

        System::setContainer($container);
    }

    private function createNewsletter(): Newsletter
    {
        return (new \ReflectionClass(Newsletter::class))->newInstanceWithoutConstructor();
    }

    /**
     * Like in the real DC_Table, the active record is the current record merged with
     * the values that have been submitted so far.
     */
    private function createDataContainer(array|null $currentRecord, array $submitted = [], int $id = 42): DC_Table
    {
        return new class($currentRecord, $submitted, $id) extends DC_Table {
            public function __construct(
                private readonly array|null $currentRecord,
                private readonly array $submitted,
                int $id,
            ) {
                $this->intId = $id;
                $this->strTable = 'tl_member';
            }

            public function getActiveRecord(): array|null
            {
                if (null === $this->currentRecord) {
                    return null;
                }

                return array_merge($this->currentRecord, $this->submitted);
            }

            public function getCurrentRecord(int|string|null $id = null, string|null $table = null): array|null
            {
                return $this->currentRecord;
            }
        };
    }
}
