<?php
declare(strict_types=1);

final class FreshExtension_brokenFeeds_Controller extends FreshRSS_ActionController {
	/**
	 * @throws Minz_ConfigurationNamespaceException
	 * @throws Minz_PDOConnectionException
	 */
	public function indexAction(): void {
		if (!FreshRSS_Auth::hasAccess()) {
			Minz_Error::error(403);
			return;
		}

		FreshRSS_View::prependTitle(_t('ext.broken_feeds.title') . ' · ');
		$categories = FreshRSS_Factory::createCategoryDao()->listCategories();
		$this->view->feeds = array_filter(FreshRSS_Category::findFeeds($categories),
			static fn (FreshRSS_Feed $feed): bool => $feed->inError());
		uasort($this->view->feeds, static fn (FreshRSS_Feed $a, FreshRSS_Feed $b): int => $b->lastError() <=> $a->lastError());
	}
}
