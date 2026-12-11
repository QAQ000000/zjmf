# 新闻与帮助文章的 SEO 和 Markdown

后台新闻中心和帮助中心的文章编辑器提供 SEO 标题、SEO 描述和 SEO 关键词。公开页的 SEO 标题留空时使用文章标题，SEO 描述留空时使用简介，简介也为空时取正文摘要。文章标签可独立编辑。

每篇公开文章从当前正文自动生成 Markdown。修改标题、SEO 字段或正文后，下一次请求即可读取最新版本。隐藏文章或所属分类后，文章的 Markdown 返回 404。

| 栏目 | HTML 示例 | Markdown 示例 |
| --- | --- | --- |
| 新闻中心 | `/newscontent/21.html` | `/newscontent/21.md` |
| 帮助中心 | `/helpcontent/22.html` | `/helpcontent/22.md` |

Markdown 和 sitemap 使用当前主题可访问的文章 HTML 地址作为 canonical。随项目提供的官网和 QRuser 主题会在 HTML 中提供 Markdown alternate 链接。`/sitemap.xml` 收录公开文章的 HTML 地址，`/llms.txt` 链接到分页的文章 Markdown 索引。公开 URL 沿用站点域名配置。

现有站点需安装 Composer 锁定的依赖，应用 `2026_12_11_000003_add_article_seo.php` 迁移并发布新的后台构建。[部署说明](deployment.md)
