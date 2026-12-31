<?php

declare(strict_types=1);

namespace MageOS\Blog\Model\Post;

use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\Blog\Api\Data\PostInterface;
use MageOS\Blog\Model\BlogPostStatus;
use MageOS\Blog\Model\Config;
use MageOS\Blog\Model\Post\Link\StoreLinkManager;
use MageOS\Blog\Model\Post\Link\TranslationLinkManager;
use MageOS\Blog\Model\ResourceModel\Post\CollectionFactory;
use MageOS\Blog\Model\StoreVisibility;
use MageOS\Blog\Model\Url\Permalink;

/**
 * Finds which post of a translation group belongs to each store view.
 */
class Translations
{
    public function __construct(
        private readonly TranslationLinkManager $translationLinks,
        private readonly StoreLinkManager $storeLinks,
        private readonly CollectionFactory $collectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly StoreVisibility $storeVisibility,
        private readonly Config $config,
        private readonly Permalink $permalink,
    ) {
    }

    /**
     * A post assigned to the store view itself comes before one assigned to all store views.
     *
     * @return array<int, PostInterface> Published posts by store ID, the default store view first.
     *                                   Empty when the post has no translations.
     */
    public function getByStore(int $postId): array
    {
        $translationIds = $this->translationLinks->getLinkedIds($postId);
        if ($translationIds === []) {
            return [];
        }

        $posts = $this->publishedPosts([$postId, ...$translationIds]);
        $storeIdsByPost = $this->storeLinks->getLinkedIdsForMany(array_keys($posts));

        $result = [];
        foreach ($this->storeIds() as $storeId) {
            $match = $this->match($storeIdsByPost, $storeId);
            if ($match !== null) {
                $result[$storeId] = $posts[$match];
            }
        }

        return $result;
    }

    public function getUrl(PostInterface $post, int $storeId): string
    {
        $store = $this->storeManager->getStore($storeId);

        return $store instanceof Store
            ? $store->getBaseUrl() . $this->permalink->getPostPath($post->getUrlKey(), $storeId)
            : '';
    }

    /**
     * @param int[] $postIds
     * @return array<int, PostInterface>
     */
    private function publishedPosts(array $postIds): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter(PostInterface::POST_ID, ['in' => $postIds]);
        $collection->addFieldToFilter(PostInterface::STATUS, (string) BlogPostStatus::Published->value);

        $posts = [];
        foreach ($collection->getItems() as $post) {
            if ($post instanceof PostInterface) {
                $posts[(int) $post->getPostId()] = $post;
            }
        }
        ksort($posts);

        return $posts;
    }

    /**
     * @param array<int, int[]> $storeIdsByPost
     */
    private function match(array $storeIdsByPost, int $storeId): ?int
    {
        $fallback = null;
        foreach ($storeIdsByPost as $postId => $storeIds) {
            if (\in_array($storeId, $storeIds, true)) {
                return $postId;
            }
            if ($fallback === null && $this->storeVisibility->isVisible($storeIds, $storeId)) {
                $fallback = $postId;
            }
        }

        return $fallback;
    }

    /**
     * The store manager lists the current store first. Every page of the group needs the same order.
     *
     * @return int[]
     */
    private function storeIds(): array
    {
        $ids = [];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            if ((bool) $store->getIsActive() && $this->config->isEnabled($storeId)) {
                $ids[] = $storeId;
            }
        }
        sort($ids);

        $defaultId = (int) $this->storeManager->getDefaultStoreView()?->getId();

        return \in_array($defaultId, $ids, true) ? array_values(array_unique([$defaultId, ...$ids])) : $ids;
    }
}
