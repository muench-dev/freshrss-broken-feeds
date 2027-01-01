<?php
declare(strict_types=1);

final class BrokenFeedsFailureReasons {
	/**
	 * @param array<int,FreshRSS_Feed> $feeds
	 * @return array<int,string> Translated explanations keyed by feed ID.
	 */
	public static function forFeeds(array $feeds): array {
		$pending = [];
		foreach ($feeds as $feed) {
			$time = $feed->lastError();
			if ($time > 1) {
				// FreshRSS logs the warning immediately before recording the timestamp.
				$pending[$time][] = $feed;
				$pending[$time - 1][] = $feed;
			}
		}
		if ($pending === []) {
			return [];
		}

		$reasons = [];
		foreach (FreshRSS_LogDAO::lines() as $line) {
			if ($line->level() !== 'warning' && $line->level() !== 'error') {
				continue;
			}
			$time = strtotime($line->date());
			if ($time === false || !isset($pending[$time])) {
				continue;
			}
			$message = $line->info();
			foreach ($pending[$time] as $feed) {
				if (isset($reasons[$feed->id()])) {
					continue;
				}
				$url = $feed->url(includeCredentials: false);
				$suffix = ' [' . $url . ']';
				if (str_ends_with($message, $suffix)) {
					$reason = self::describe(substr($message, 0, -strlen($suffix)));
				} elseif ($message === 'Muting gone feed: ' . $url) {
					$reason = self::httpReason(410);
				} elseif (str_starts_with($message, 'For that domain, will first retry after ') && str_ends_with($message, '. ' . $url)) {
					$reason = _t('ext.broken_feeds.retry');
				} else {
					continue;
				}
				if ($reason !== null) {
					$reasons[$feed->id()] = $reason;
				}
			}
		}
		return $reasons;
	}

	// Log messages can contain credentials, private URLs and remote content.
	private static function describe(string $message): ?string {
		if (preg_match('/^(?:Retrieved unsupported status code "|HTTP )([1-5]\d\d)\b/', $message, $match) === 1) {
			return self::httpReason((int)$match[1]);
		}
		if (preg_match('/^cURL error (\d{1,3}):/', $message, $match) === 1) {
			$code = (int)$match[1];
			$description = match ($code) {
				6 => _t('ext.broken_feeds.dns'),
				7 => _t('ext.broken_feeds.connection'),
				28 => _t('ext.broken_feeds.timeout'),
				35 => _t('ext.broken_feeds.tls'),
				47 => _t('ext.broken_feeds.redirects'),
				52 => _t('ext.broken_feeds.empty_response'),
				60 => _t('ext.broken_feeds.certificate'),
				default => curl_strerror($code),
			};
			return 'cURL ' . $code . ' — ' . $description;
		}
		return match (true) {
			str_starts_with($message, 'Failed to resolve domain:') => _t('ext.broken_feeds.dns'),
			str_starts_with($message, 'URL is not allowed to be resolved:'),
			str_starts_with($message, 'Connection to this address is not allowed:') => _t('ext.broken_feeds.blocked'),
			str_contains($message, ' is invalid XML,') => _t('ext.broken_feeds.xml'),
			str_ends_with($message, 'Empty body.') => _t('ext.broken_feeds.empty_response'),
			str_starts_with($message, 'A feed could not be found at ') => _t('ext.broken_feeds.invalid_feed'),
			$message === 'HTML+XPath Web scraping failed for',
			$message === 'XML+XPath parsing failed for' => _t('ext.broken_feeds.xpath'),
			$message === 'JSON dot notation parsing failed for', $message === 'JSON Feed parsing failed for',
			$message === 'HTML+XPath+JSON parsing failed for' => _t('ext.broken_feeds.json'),
			$message === 'Plain text loading failed for' => _t('ext.broken_feeds.text'),
			default => null,
		};
	}

	private static function httpReason(int $code): string {
		$description = match ($code) {
			401 => _t('ext.broken_feeds.auth'),
			403 => _t('ext.broken_feeds.forbidden'),
			404 => _t('ext.broken_feeds.not_found'),
			410 => _t('ext.broken_feeds.gone'),
			429 => _t('ext.broken_feeds.rate_limit'),
			503 => _t('ext.broken_feeds.service'),
			default => $code >= 500 ? _t('ext.broken_feeds.server') : _t('ext.broken_feeds.status'),
		};
		return 'HTTP ' . $code . ' — ' . $description;
	}
}
