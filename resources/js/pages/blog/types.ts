export interface BlogArticleSection {
    heading?: string;
    paragraphs: string[];
}

export interface BlogArticle {
    id: string;
    slug: string;
    title: string;
    excerpt: string;
    category: string;
    author: string;
    date: string;
    readTime: string;
    imageUrl: string | null;
    sections: BlogArticleSection[];
}

export interface BlogIndexPageProps {
    categories: string[];
    articles: BlogArticle[];
}

export interface BlogShowPageProps {
    article: BlogArticle;
    relatedArticles: BlogArticle[];
}
