<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Tests\Job;

use Contao\CoreBundle\Filesystem\FileDownloadHelper;
use Contao\CoreBundle\Filesystem\FilesystemItem;
use Contao\CoreBundle\Filesystem\PublicUri\TemporaryAccessOption;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Job\Job;
use Contao\CoreBundle\Job\Jobs;
use Contao\CoreBundle\Job\Owner;
use Contao\CoreBundle\Job\Status;
use Contao\CoreBundle\Messenger\Message\JobIdAwareMessageInterface;
use Contao\CoreBundle\Messenger\Message\JobIdAwareMessageTrait;
use Contao\FrontendUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class JobsTest extends AbstractJobsTestCase
{
    public function testCreateChildJob(): void
    {
        $jobs = $this->getJobs($this->mockSecurity(42));
        $parent = $jobs->createJob('job-type');

        $child = $jobs->createChildJob($parent);

        $this->assertSame($parent, $child->getParent());
    }

    #[DataProvider('createJobProvider')]
    public function testCreateJob(bool $userLoggedIn): void
    {
        $jobs = $this->getJobs($this->mockSecurity($userLoggedIn ? 42 : null));
        $job = $jobs->createJob('job-type');

        $this->assertSame($userLoggedIn ? 42 : Owner::SYSTEM, $job->getOwner()->getId());
    }

    public function testRemoveJob(): void
    {
        $jobs = $this->getJobs();
        $job = $jobs->createJob('job-type');

        $this->assertInstanceOf(Job::class, $jobs->getByUuid($job->getUuid()));

        $jobs->removeJob($job);
        $this->assertNull($jobs->getByUuid($job->getUuid()));
    }

    #[DataProvider('withProgressFromAmountsProvider')]
    public function testWithProgressFromFixedAmounts(int|null $total, int $amount, float $expectedProgress): void
    {
        $jobs = $this->getJobs($this->mockSecurity());

        $job = $jobs->createJob('job-type');
        $job = $job->withProgressFromAmounts($amount, $total);

        $this->assertSame($expectedProgress, $job->getProgress());
    }

    public function testWithProgressFromUnknownTotal(): void
    {
        $jobs = $this->getJobs($this->mockSecurity());

        $job = $jobs->createJob('job-type');
        $job = $job->withProgressFromAmounts(100);

        $this->assertGreaterThan(0, $job->getProgress());
        $this->assertLessThan(100, $job->getProgress());
    }

    public static function withProgressFromAmountsProvider(): iterable
    {
        yield 'basic 25%' => [200, 50, 25.0];
        yield 'zero total returns same' => [0, 50, 0.0];
        yield 'cap to 100%' => [100, 200, 100.0];
        yield 'not negative' => [100, -50, 0.0];
        yield 'exact 100%' => [100, 100, 100.0];
        yield 'fractional percentage' => [3, 1, 100 / 3];
    }

    public static function createJobProvider(): iterable
    {
        yield 'No logged in user' => [false];
        yield 'Logged in back end user' => [true];
    }

    public function testCreateSystemJob(): void
    {
        $jobs = $this->getJobs();
        $job = $jobs->createSystemJob('my-type');

        $this->assertSame(Owner::SYSTEM, $job->getOwner()->getId());
    }

    public function testCreateUserJobThrowsExceptionIfNoUser(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Cannot create a user job without having a user ID.');

        $jobs = $this->getJobs($this->mockSecurity());
        $jobs->createUserJob('job-type');
    }

    public function testEncodesAndDecodesDataCorrectlyForDCTable(): void
    {
        $jobs = $this->getJobs();

        $job = $jobs->createUserJob('strange > type', 42);
        $job = $jobs->getByUuid($job->getUuid());

        $this->assertSame('strange > type', $job->getType());
    }

    public function testFindingMyNewOrPendingRestrictsCorrectly(): void
    {
        $securityUser1 = $this->mockSecurity(1);
        $securityUser2 = $this->mockSecurity(2);

        $jobsUser1 = $this->getJobs($securityUser1);
        $jobsUser2 = $this->getJobs($securityUser2);

        $uuid1 = $jobsUser1->createUserJob('my-type')->getUuid();
        $uuid2 = $jobsUser1->createSystemJob('my-type')->getUuid();
        $uuid3 = $jobsUser1->createSystemJob('my-type', false)->getUuid();

        $uuid4 = $jobsUser2->createUserJob('my-type')->getUuid();

        $this->assertContains($uuid1, $this->jobsToUuids($jobsUser1->findMyNewOrPending()));
        $this->assertContains($uuid2, $this->jobsToUuids($jobsUser1->findMyNewOrPending()));
        $this->assertNotContains($uuid3, $this->jobsToUuids($jobsUser1->findMyNewOrPending()));
        $this->assertNotContains($uuid4, $this->jobsToUuids($jobsUser1->findMyNewOrPending()));

        $this->assertNotContains($uuid1, $this->jobsToUuids($jobsUser2->findMyNewOrPending()));
        $this->assertNotContains($uuid2, $this->jobsToUuids($jobsUser2->findMyNewOrPending()));
        $this->assertNotContains($uuid3, $this->jobsToUuids($jobsUser2->findMyNewOrPending()));
        $this->assertContains($uuid4, $this->jobsToUuids($jobsUser2->findMyNewOrPending()));
    }

    public function testFindMyRecentIncludesJobsInWindow(): void
    {
        $securityUser1 = $this->mockSecurity(1);
        $securityUser2 = $this->mockSecurity(2);

        $clock = new MockClock();
        $jobsUser1 = $this->getJobs($securityUser1, $clock);
        $jobsUser2 = $this->getJobs($securityUser2, $clock);

        $oldCompletedJob = $jobsUser1->createUserJob('my-type')->markCompleted();
        $jobsUser1->persist($oldCompletedJob);

        $clock->modify('+30 minutes');

        $newJob = $jobsUser1->createUserJob('my-type');
        $pendingJob = $jobsUser1->createUserJob('my-type')->markPending();
        $completedJob = $jobsUser1->createUserJob('my-type')->markCompleted();

        $otherJob = $jobsUser2->createUserJob('my-type');

        $jobsUser1->persist($pendingJob);
        $jobsUser1->persist($completedJob);

        $uuids = $this->jobsToUuids($jobsUser1->findMyRecent(60));

        $this->assertContains($newJob->getUuid(), $uuids);
        $this->assertContains($pendingJob->getUuid(), $uuids);
        $this->assertContains($completedJob->getUuid(), $uuids);
        $this->assertNotContains($oldCompletedJob->getUuid(), $uuids);
        $this->assertNotContains($otherJob->getUuid(), $uuids);
    }

    public function testDispatchJob(): void
    {
        $message = new class implements JobIdAwareMessageInterface {
            use JobIdAwareMessageTrait;
        };

        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->with($message)
            ->willReturn(new Envelope($message))
        ;

        $jobs = $this->getJobs($this->mockSecurity(42), messageBus: $messageBus);
        $job = $jobs->createUserJob('my-type');

        $jobs->dispatchJob($message, $job);

        $this->assertSame($message->getJobId(), $job->getUuid());
    }

    public function testStatusOfChildrenUpdatesParentJobStatus(): void
    {
        $jobs = $this->getJobs($this->mockSecurity(42));
        $parentJob = $jobs->createUserJob('my-type');
        $childJob1 = $jobs->createUserJob('my-type')->withMetadata(['child-1']);
        $childJob2 = $jobs->createUserJob('my-type')->withMetadata(['child-2']);

        $parentJob = $parentJob->withChildren([$childJob1, $childJob2]);
        $jobs->persist($parentJob);

        $parentJob = $jobs->getByUuid($parentJob->getUuid());
        $childJob1 = $jobs->getByUuid($childJob1->getUuid());
        $childJob2 = $jobs->getByUuid($childJob2->getUuid());

        $this->assertNull($parentJob->getParent());
        $this->assertSame($parentJob->getUuid(), $childJob1->getParent()->getUuid());
        $this->assertSame($parentJob->getUuid(), $childJob2->getParent()->getUuid());

        $this->assertSame(Status::new, $jobs->getByUuid($parentJob->getUuid())->getStatus());
        $this->assertSame(Status::new, $jobs->getByUuid($childJob1->getUuid())->getStatus());
        $this->assertSame(Status::new, $jobs->getByUuid($childJob2->getUuid())->getStatus());

        $childJob2 = $childJob2->markPending();
        $jobs->persist($childJob2);

        $parentJob = $jobs->getByUuid($parentJob->getUuid());
        $childJob1 = $jobs->getByUuid($childJob1->getUuid());
        $childJob2 = $jobs->getByUuid($childJob2->getUuid());

        $this->assertSame(Status::pending, $jobs->getByUuid($parentJob->getUuid())->getStatus());
        $this->assertSame(Status::new, $jobs->getByUuid($childJob1->getUuid())->getStatus());
        $this->assertSame(Status::pending, $jobs->getByUuid($childJob2->getUuid())->getStatus());

        $childJob2 = $childJob2->markCompleted();
        $jobs->persist($childJob2);

        $parentJob = $jobs->getByUuid($parentJob->getUuid());
        $childJob1 = $jobs->getByUuid($childJob1->getUuid());
        $childJob2 = $jobs->getByUuid($childJob2->getUuid());

        $this->assertSame(Status::pending, $jobs->getByUuid($parentJob->getUuid())->getStatus());
        $this->assertSame(Status::new, $jobs->getByUuid($childJob1->getUuid())->getStatus());
        $this->assertSame(Status::completed, $jobs->getByUuid($childJob2->getUuid())->getStatus());

        $childJob1 = $childJob1->markPending();
        $jobs->persist($childJob1);

        $parentJob = $jobs->getByUuid($parentJob->getUuid());
        $childJob1 = $jobs->getByUuid($childJob1->getUuid());
        $childJob2 = $jobs->getByUuid($childJob2->getUuid());

        $this->assertSame(Status::pending, $jobs->getByUuid($parentJob->getUuid())->getStatus());
        $this->assertSame(Status::pending, $jobs->getByUuid($childJob1->getUuid())->getStatus());
        $this->assertSame(Status::completed, $jobs->getByUuid($childJob2->getUuid())->getStatus());

        $childJob1 = $childJob1->markCompleted();
        $jobs->persist($childJob1);

        $parentJob = $jobs->getByUuid($parentJob->getUuid());
        $childJob1 = $jobs->getByUuid($childJob1->getUuid());
        $childJob2 = $jobs->getByUuid($childJob2->getUuid());

        $this->assertSame(Status::completed, $jobs->getByUuid($parentJob->getUuid())->getStatus());
        $this->assertSame(Status::completed, $jobs->getByUuid($childJob1->getUuid())->getStatus());
        $this->assertSame(Status::completed, $jobs->getByUuid($childJob2->getUuid())->getStatus());
    }

    public function testDeniesAccessToUserJobWithoutLoggedInUser(): void
    {
        $jobs = $this->getJobs($this->mockSecurity());
        $job = Job::new('type', new Owner(42));

        $this->assertFalse($jobs->hasAccess($job));
    }

    public function testHasAccessForSystemOwnerIsAlwaysTrue(): void
    {
        $jobs = $this->getJobs();
        $job = Job::new('type', Owner::asSystem());

        $this->assertTrue($jobs->hasAccess($job));
    }

    public function testHasAccessWithMatchingOwner(): void
    {
        $jobs = $this->getJobs($this->mockSecurity(42));
        $job = Job::new('type', new Owner(42));

        $this->assertTrue($jobs->hasAccess($job));
    }

    public function testHasAccessWithDifferentOwnerIsFalse(): void
    {
        $jobs = $this->getJobs($this->mockSecurity(1));
        $job = Job::new('type', new Owner(42));

        $this->assertFalse($jobs->hasAccess($job));
    }

    public function testAttachments(): void
    {
        $jobs = $this->getJobs($this->mockSecurity(42));
        $this->assertCount(0, $jobs->getAttachments('i-do-not-exist'));

        $job = $jobs->createUserJob('type', 42);

        $jobs->addAttachment($job, 'my-attachment-key', 'foobar');
        $jobs->addAttachment($job, 'my-other-attachment-key', 'foobar');

        $this->assertNull($jobs->getAttachment($job, 'i-do-not-exist'));

        $attachment = $jobs->getAttachment($job, 'my-attachment-key');
        $this->assertSame('my-attachment-key', $attachment->getFilesystemItem()->getName());
        $this->assertSame('/permanent-url', $attachment->getDownloadUrl());
        $this->assertCount(2, iterator_to_array($this->vfs->listContents($job->getUuid())));
        $this->assertCount(2, $jobs->getAttachments($job->getUuid()));

        $jobs->removeAttachments($job->getUuid());
        $this->assertCount(0, iterator_to_array($this->vfs->listContents($job->getUuid())));
        $this->assertCount(0, $jobs->getAttachments($job->getUuid()));
    }

    public function testAttachmentLinksAreIssuedOnlyForAccessibleJobs(): void
    {
        $helper = $this->createMock(FileDownloadHelper::class);

        $this->vfs = $this->createAttachmentStorage($helper);

        $jobs = $this->getJobs($this->mockSecurity(42));
        $mine = $jobs->createUserJob('type', 42);
        $other = $jobs->createUserJob('type', 1);

        $jobs->addAttachment($mine, 'manual.txt', 'content');
        $jobs->addAttachment($other, 'manual.txt', 'content');

        $helper
            ->expects($this->once())
            ->method('generateUrl')
            ->with(
                'test',
                $mine->getUuid().'/manual.txt',
                $this->callback(static fn (TemporaryAccessOption $option): bool => Jobs::ATTACHMENT_URL_TTL === $option->getTtl()),
                null,
                HeaderUtils::DISPOSITION_ATTACHMENT,
            )
            ->willReturn('/signed-download')
        ;

        $this->assertSame([], $jobs->getAttachments($other));
        $this->assertNull($jobs->getAttachment($other, 'manual.txt'));
        $this->assertSame('/signed-download', $jobs->getAttachments($mine)[0]->getDownloadUrl());
    }

    #[TestWith([false], 'anonymous')]
    #[TestWith([true], 'frontend member')]
    public function testUserJobAttachmentsRequireABackendUser(bool $member): void
    {
        $security = $this->createConfiguredStub(Security::class, ['getUser' => $member ? $this->createStub(FrontendUser::class) : null]);

        $jobs = $this->getJobs($security);
        $job = $jobs->createUserJob('type', 42);

        $jobs->addAttachment($job, 'manual.txt', 'content');

        $this->assertSame([], $jobs->getAttachments($job));
        $this->assertNull($jobs->getAttachment($job, 'manual.txt'));
    }

    public function testAttachmentMustBelongToTheRequestedJob(): void
    {
        $this->vfs = $this->createMock(VirtualFilesystemInterface::class);

        $jobs = $this->getJobs($this->mockSecurity(42));
        $job = $jobs->createUserJob('type', 42);

        $this->vfs
            ->method('get')
            ->willReturn(new FilesystemItem(true, 'another-job/manual.txt'))
        ;
        $this->vfs
            ->expects($this->never())
            ->method('generatePublicUri')
        ;

        $this->assertNull($jobs->getAttachment($job, 'manual.txt'));
    }

    public function testPrune(): void
    {
        // Add job for 2 days ago
        $jobs = $this->getJobs(null, new MockClock(new \DateTimeImmutable('-2 days')));
        $job1 = $jobs->createUserJob('type', 1);

        $jobs->addAttachment($job1, 'my-attachment-key', 'foobar');

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, 'foobar');
        rewind($stream);

        $jobs->addAttachment($job1, 'my-other-attachment-key', $stream);

        $this->assertNotNull($jobs->getByUuid($job1->getUuid()));
        $this->assertCount(1, iterator_to_array($this->vfs->listContents('')));

        // Add job now
        $jobs = $this->getJobs();
        $job2 = $jobs->createUserJob('type', 2);

        $jobs->addAttachment($job2, 'my-attachment-key', 'foobar');

        $this->assertNotNull($jobs->getByUuid($job2->getUuid()));
        $this->assertCount(2, iterator_to_array($this->vfs->listContents('')));

        // Prune now
        $jobs->prune(86400);

        // Job one must now be deleted as well as its attachments
        $this->assertNull($jobs->getByUuid($job1->getUuid()));
        $this->assertCount(0, iterator_to_array($this->vfs->listContents($job1->getUuid())));
        $this->assertCount(1, iterator_to_array($this->vfs->listContents('')));

        // But job 2 must still exist
        $this->assertNotNull($jobs->getByUuid($job2->getUuid()));
        $this->assertCount(1, iterator_to_array($this->vfs->listContents('')));
    }

    /**
     * @param array<Job> $jobs
     *
     * @return array<string>
     */
    private function jobsToUuids(array $jobs): array
    {
        return array_map(static fn (Job $job) => $job->getUuid(), $jobs);
    }
}
