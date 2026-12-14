<?php

declare(strict_types=1);

namespace CodeQ\PublishNotifier;

use Maknz\Slack\Client;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Configuration\Exception\InvalidConfigurationException;
use Neos\Flow\Http\BaseUriProvider;
use Neos\Flow\Http\Exception as HttpException;
use Neos\Neos\Domain\Model\WorkspaceClassification;
use Neos\Neos\Domain\Service\UserService;
use Neos\Neos\Domain\Service\WorkspaceService;
use Neos\SymfonyMailer\Service\MailerService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\TextPart;

#[Flow\Scope('singleton')]
class Notifier
{
	#[Flow\Inject]
	protected MailerService $mailerService;

	#[Flow\Inject]
	protected LoggerInterface $systemLogger;

	#[Flow\Inject]
	protected UserService $userService;

	#[Flow\Inject]
	protected WorkspaceService $workspaceService;

	#[Flow\Inject]
	protected BaseUriProvider $baseUriProvider;

	#[Flow\InjectConfiguration(path: 'http.baseUri', package: 'Neos.Flow')]
	protected ?string $baseUri;

	protected array $settings;

	public function injectSettings(array $settings): void
	{
		$this->settings = $settings;
	}

	/**
	 * Called after changes were published to the target workspace. Failures are logged instead of thrown,
	 * because the publication itself has already happened and must not be reported as failed.
	 */
	public function notify(ContentRepositoryId $contentRepositoryId, WorkspaceName $targetWorkspaceName, bool $targetWorkspaceHadPendingChanges): void
	{
		try {
			$metadata = $this->workspaceService->getWorkspaceMetadata($contentRepositoryId, $targetWorkspaceName);

			if ($metadata->classification === WorkspaceClassification::PERSONAL) {
				return;
			}

			if ($metadata->classification === WorkspaceClassification::ROOT) {
				if (!$this->settings['notify']['publicWorkspace']) {
					return;
				}
			} elseif ($targetWorkspaceHadPendingChanges) {
				if (!$this->settings['notify']['internalWorkspace']['onAdditionalChange']) {
					return;
				}
			} elseif (!$this->settings['notify']['internalWorkspace']['onFirstChange']) {
				return;
			}

			$currentUserName = $this->userService->getCurrentUser()?->getLabel() ?? 'Unknown user';
			$reviewUrl = $this->buildReviewUrl($targetWorkspaceName);

			$this->sendEmails($currentUserName, $metadata->title->value, $reviewUrl);
			$this->sendSlackMessages($currentUserName, $metadata->title->value, $reviewUrl);
		} catch (\Throwable $throwable) {
			$this->systemLogger->error(sprintf('CodeQ.PublishNotifier could not notify about publishing to workspace "%s": %s', $targetWorkspaceName->value, $throwable->getMessage()), ['exception' => $throwable]);
		}
	}

	/**
	 * @throws HttpException
	 */
	protected function buildReviewUrl(WorkspaceName $workspaceName): string
	{
		$baseUri = (string)($this->baseUri ?? $this->baseUriProvider->getConfiguredBaseUriOrFallbackToCurrentRequest());
		return sprintf('%1$s/neos/management/workspace/review?moduleArguments[workspace]=%2$s', rtrim($baseUri, '/'), rawurlencode($workspaceName->value));
	}

	/**
	 * @throws InvalidConfigurationException
	 */
	protected function sendEmails(string $currentUserName, string $targetWorkspaceTitle, string $reviewUrl): void
	{
		if (!$this->settings['email']['enabled']) {
			return;
		}
		if (!$this->settings['email']['senderAddress']) {
			throw new InvalidConfigurationException('The CodeQ.PublishNotifier email.senderAddress configuration does not exist.');
		}
		if (!$this->settings['email']['notifyEmails']) {
			throw new InvalidConfigurationException('The CodeQ.PublishNotifier email.notifyEmails configuration does not exist.');
		}

		$senderAddress = $this->settings['email']['senderAddress'];
		$senderName = $this->settings['email']['senderName'];
		$subject = sprintf($this->settings['email']['subject'], $currentUserName);
		$body = new TextPart(sprintf($this->settings['email']['body'], $currentUserName, $targetWorkspaceTitle, $reviewUrl), 'utf-8', 'plain');

		foreach ($this->settings['email']['notifyEmails'] as $email) {
			try {
				$mail = new Email();
				$mail
					->from(new Address($senderAddress, $senderName))
					->to(new Address($email))
					->subject($subject);
				$mail->setBody($body);
				$this->mailerService->getMailer()->send($mail);
			} catch (\Exception $exception) {
				$this->systemLogger->error($exception->getMessage(), ['exception' => $exception]);
			}
		}
	}

	/**
	 * @throws InvalidConfigurationException
	 */
	protected function sendSlackMessages(string $currentUserName, string $targetWorkspaceTitle, string $reviewUrl): void
	{
		if (!$this->settings['slack']['enabled']) {
			return;
		}
		if (($this->settings['slack']['postTo'] ?? []) === []) {
			throw new InvalidConfigurationException('The CodeQ.PublishNotifier slack.postTo configuration expects at least one target if enabled.');
		}

		$message = sprintf($this->settings['slack']['message'], $currentUserName, $targetWorkspaceTitle, $reviewUrl);

		foreach ($this->settings['slack']['postTo'] as $postToKey => $postTo) {
			if (!($postTo['webhookUrl'] ?? null)) {
				throw new InvalidConfigurationException('The CodeQ.PublishNotifier slack.postTo ' . $postToKey . ' requires a webhookUrl.');
			}

			$client = new Client($postTo['webhookUrl'], $postTo['clientSettings'] ?? []);
			$client->createMessage()->send($message);
		}
	}
}
