import { BlogApi } from '../support/api';
import { expect, test } from '../support/test';

const card = '.mageos-blog-container .mageos-blog-card';

test('a post opens from a list and leads back to its tag and author', async ({ page, blog }) => {
    await page.goto(`blog/category/${blog.categoryKey}`);
    await page.locator(`.mageos-blog-card__title a[href$="/${blog.widePostKey}"]`).click();
    await expect(page).toHaveURL(new RegExp(`/${blog.widePostKey}$`));
    await expect(page.locator(`.mageos-blog-related__item a[href$="/${blog.plainPostKey}"]`)).toBeVisible();
    await expect(page.locator('.mageos-blog-share a').first()).toBeVisible();

    await page.locator('.mageos-blog-tags a').click();
    await expect(page).toHaveURL(new RegExp(`/${blog.tagKey}$`));
    await expect(page.locator(card).first()).toBeVisible();

    await page.locator(`.mageos-blog-card__meta a[href$="/${blog.author.slug}"]`).first().click();
    await expect(page).toHaveURL(new RegExp(`/${blog.author.slug}$`));
    await expect(page.locator(card).first()).toBeVisible();
});

test('the next page shows other posts', async ({ page, blog }) => {
    const titles = () => page.locator(`${card}__title`).allInnerTexts();
    await page.goto(`blog/category/${blog.categoryKey}`);
    const first = await titles();
    await page.locator('.mageos-blog-pagination a[rel="next"]').click();
    await expect(page.locator('.mageos-blog-pagination [aria-current="page"]')).toHaveText('2');
    const second = await titles();

    expect(second.length).toBeGreaterThan(0);
    expect(second.filter((title) => first.includes(title))).toEqual([]);
});

test('the sidebar searches the blog and opens a month of the archive', async ({ page, blog }) => {
    await page.goto('blog');
    await page.locator('.mageos-blog-sidebar input[name="q"]').fill(blog.searchWord);
    await page.locator('.mageos-blog-sidebar__search button').click();
    await expect(page).toHaveURL(new RegExp(`q=${blog.searchWord}`));
    await expect(page.locator(card).first()).toBeVisible();

    await page.locator(`.mageos-blog-sidebar a[href*="month=${blog.month}"]`).click();
    await expect(page).toHaveURL(new RegExp(`month=${blog.month}`));
    await expect(page.locator(card).first()).toBeVisible();
});

test('opening a post counts a view', async ({ page, blog }) => {
    const counted = page.waitForResponse((response) => /incrementviews/i.test(response.url()));
    await page.goto(`blog/${blog.plainPostKey}`);

    expect((await counted).ok()).toBe(true);
});

test('a cached post shows the new name of its author', async ({ page, blog, baseURL }, testInfo) => {
    const author = page.locator('.mageos-blog-post__meta a');
    await page.goto(`blog/${blog.plainPostKey}`);
    await expect(author).toBeVisible();

    const name = `Renamed ${testInfo.project.name} ${Date.now()}`;
    const api = await BlogApi.login(baseURL as string);
    await api.update('authors', blog.author.id, 'author', { name, slug: blog.author.slug });
    await api.dispose();
    await page.goto(`blog/${blog.plainPostKey}`);

    await expect(author).toHaveText(name);
});
