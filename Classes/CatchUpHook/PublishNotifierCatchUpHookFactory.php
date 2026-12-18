<?php

declare(strict_types=1);

namespace CodeQ\PublishNotifier\CatchUpHook;

use CodeQ\PublishNotifier\Notifier;
use Neos\ContentRepository\Core\Projection\CatchUpHook\CatchUpHookFactoryDependencies;
use Neos\ContentRepository\Core\Projection\CatchUpHook\CatchUpHookFactoryInterface;
use Neos\Neos\Domain\Service\WorkspacePublishingService;

final class PublishNotifierCatchUpHookFactory implements CatchUpHookFactoryInterface
{
	public function __construct(
		private readonly Notifier $notifier,
		private readonly WorkspacePublishingService $workspacePublishingService,
	) {
	}

	public function build(CatchUpHookFactoryDependencies $dependencies): PublishNotifierCatchUpHook
	{
		return new PublishNotifierCatchUpHook(
			$dependencies->contentRepositoryId,
			$this->notifier,
			$this->workspacePublishingService,
		);
	}
}
