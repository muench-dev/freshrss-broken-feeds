<?php
declare(strict_types=1);

final class BrokenFeedsExtension extends Minz_Extension {
	#[\Override]
	public function init(): void {
		parent::init();
		$this->registerTranslates();
		$this->registerController('brokenFeeds');
		$this->registerHook(Minz_HookType::MenuConfigurationEntry, self::menuEntry(...));

		$fromList = Minz_Request::is('subscription', 'feed') && Minz_Request::paramString('from') === 'brokenFeeds'
			&& !Minz_Request::isPost() && !Minz_Request::paramBoolean('ajax') && FreshRSS_Auth::hasAccess();
		if (Minz_Request::is('brokenFeeds', 'index') || $fromList) {
			require_once __DIR__ . '/FailureReasons.php';
			$this->registerViews();
		}
	}

	private static function menuEntry(): string {
		if (!FreshRSS_Auth::hasAccess()) {
			return '';
		}

		$active = Minz_Request::controllerName() === 'brokenFeeds' ? ' active' : '';
		return '<li class="item' . $active . '"><a href="' . _url('brokenFeeds', 'index') . '">'
			. _t('ext.broken_feeds.title') . '</a></li>';
	}
}
