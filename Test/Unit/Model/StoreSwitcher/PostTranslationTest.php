<?php

declare(strict_types=1);

namespace MageOS\Blog\Test\Unit\Model\StoreSwitcher;

use Magento\Framework\HTTP\PhpEnvironment\Request;
use Magento\Framework\HTTP\PhpEnvironment\RequestFactory;
use Magento\Store\Model\Store;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use MageOS\Blog\Api\Data\PostInterface;
use MageOS\Blog\Model\Post\Translations;
use MageOS\Blog\Model\StoreSwitcher\PostTranslation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PostTranslationTest extends TestCase
{
    private const URL = 'https://shop.test/current';

    #[Test]
    #[DataProvider('paths')]
    public function the_store_code_is_not_part_of_the_searched_path(bool $codeInUrl, string $path, string $searched): void
    {
        $finder = $this->createMock(UrlFinderInterface::class);
        $finder->expects(self::once())->method('findOneByData')->with([
            UrlRewrite::REQUEST_PATH => $searched,
            UrlRewrite::STORE_ID => 1,
            UrlRewrite::ENTITY_TYPE => 'blog_post',
        ])->willReturn(null);

        self::assertSame(self::URL, $this->switch($finder, [], $path, $codeInUrl));
    }

    /**
     * @return array<string, array{bool, string, string}>
     */
    public static function paths(): array
    {
        return [
            'plain' => [false, '/blog/hello', 'blog/hello'],
            'with store code' => [true, '/ita/blog/hello', 'blog/hello'],
            'same name as the code, codes off' => [false, '/ita/hello', 'ita/hello'],
        ];
    }

    #[Test]
    public function a_linked_post_opens_its_translation(): void
    {
        self::assertSame(
            'https://shop.test/ciao',
            $this->switch($this->finderWithPost(), [2 => $this->createMock(PostInterface::class)])
        );
    }

    #[Test]
    public function a_post_without_one_for_the_store_view_is_left_to_magento(): void
    {
        self::assertSame(self::URL, $this->switch($this->finderWithPost(), []));
    }

    private function finderWithPost(): UrlFinderInterface
    {
        $rewrite = $this->createMock(UrlRewrite::class);
        $rewrite->method('getEntityId')->willReturn(7);
        $finder = $this->createMock(UrlFinderInterface::class);
        $finder->method('findOneByData')->willReturn($rewrite);

        return $finder;
    }

    /**
     * @param array<int, PostInterface> $posts
     */
    private function switch(
        UrlFinderInterface $finder,
        array $posts,
        string $path = '/blog/hello',
        bool $codeInUrl = false
    ): string {
        $request = $this->createMock(Request::class);
        $request->method('getPathInfo')->willReturn($path);
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->method('create')->willReturn($request);

        $translations = $this->createMock(Translations::class);
        $translations->method('getByStore')->willReturn($posts);
        $translations->method('getUrl')->willReturn('https://shop.test/ciao');

        $from = $this->createMock(Store::class);
        $from->method('getId')->willReturn(1);
        $target = $this->createMock(Store::class);
        $target->method('getId')->willReturn(2);
        $target->method('getCode')->willReturn('ita');
        $target->method('isUseStoreInUrl')->willReturn($codeInUrl);

        return (new PostTranslation($finder, $requestFactory, $translations))->switch($from, $target, self::URL);
    }
}
