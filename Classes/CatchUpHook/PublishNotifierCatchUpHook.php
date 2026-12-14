<?php

declare(strict_types=1);

namespace CodeQ\PublishNotifier\CatchUpHook;

use CodeQ\PublishNotifier\Notifier;
use Neos\ContentRepository\Core\EventStore\EventInterface;
use Neos\ContentRepository\Core\Feature\Common\EmbedsWorkspaceName;
use Neos\ContentRepository\Core\Feature\WorkspacePublication\Event\WorkspaceWasPublished;
use Neos\ContentRepository\Core\Projection\CatchUpHook\CatchUpHookInterface;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Exception\WorkspaceDoesNotExist;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepository\Core\Subscription\SubscriptionStatus;
use Neos\EventStore\Model\EventEnvelope;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Domain\Service\WorkspacePublishingService;

/**
 * Hooked into the pending changes projection: onBeforeEvent runs before that projection applies the event,
 * so the pending changes counted there are those the target workspace had before the publication.
 */
#[Flow\Proxy(false)]
final class PublishNotifierCatchUpHook implements CatchUpHookInterface
{
	private bool $isActive = false;

	/**
	 * @var array<string, int>
	 */
	private array $pendingChangesBeforePublication = [];

	/**
	 * @var array<string, WorkspaceName>
	 */
	private array $publishedTargetWorkspaces = [];

	public function __construct(
		private readonly ContentRepositoryId $contentRepositoryId,
		private readonly Notifier $notifier,
		private readonly WorkspacePublishingService $workspacePublishingService,
	) {
	}

	public function onBeforeCatchUp(SubscriptionStatus $subscriptionStatus): void
	{
		// replays and setup must not notify anybody about publications that happened long ago
		$this->isActive = $subscriptionStatus === SubscriptionStatus::ACTIVE;
		$this->pendingChangesBeforePublication = [];
		$this->publishedTargetWorkspaces = [];
	}

	public function onBeforeEvent(EventInterface $eventInstance, EventEnvelope $eventEnvelope): void
	{
		if (!$this->isActive) {
			return;
		}
		// the published events reach the target workspace before WorkspaceWasPublished, so the first event of a
		// catch-up that touches a workspace is the moment to count its pending changes
		if ($eventInstance instanceof WorkspaceWasPublished) {
			$this->rememberPendingChanges($eventInstance->targetWorkspaceName);
			return;
		}
		if ($eventInstance instanceof EmbedsWorkspaceName) {
			$this->rememberPendingChanges($eventInstance->getWorkspaceName());
		}
	}

	public function onAfterEvent(EventInterface $eventInstance, EventEnvelope $eventEnvelope): void
	{
		if (!$this->isActive || !$eventInstance instanceof WorkspaceWasPublished) {
			return;
		}
		$this->publishedTargetWorkspaces[$eventInstance->targetWorkspaceName->value] = $eventInstance->targetWorkspaceName;
	}

	public function onAfterBatchCompleted(): void
	{
	}

	public function onAfterCatchUp(): void
	{
		foreach ($this->publishedTargetWorkspaces as $key => $targetWorkspaceName) {
			$this->notifier->notify(
				$this->contentRepositoryId,
				$targetWorkspaceName,
				($this->pendingChangesBeforePublication[$key] ?? 0) > 0
			);
		}
		$this->pendingChangesBeforePublication = [];
		$this->publishedTargetWorkspaces = [];
	}

	protected function rememberPendingChanges(WorkspaceName $workspaceName): void
	{
		if (array_key_exists($workspaceName->value, $this->pendingChangesBeforePublication)) {
			return;
		}
		try {
			$this->pendingChangesBeforePublication[$workspaceName->value] = $this->workspacePublishingService->countPendingWorkspaceChanges($this->contentRepositoryId, $workspaceName);
		} catch (WorkspaceDoesNotExist) {
			$this->pendingChangesBeforePublication[$workspaceName->value] = 0;
		}
	}
}
