import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calendar, Clock } from 'lucide-react';
import { useMemo, useState } from 'react';
import { HomeLayout } from '@/layouts/home-layout';
import { home } from '@/routes';
import { show as showBlog } from '@/routes/blog';
import type { BlogIndexPageProps } from './types';

export default function BlogIndexPage({
    categories,
    articles,
}: BlogIndexPageProps) {
    const [activeCategory, setActiveCategory] = useState('Semua');

    const filteredArticles = useMemo(() => {
        if (activeCategory === 'Semua') {
            return articles;
        }

        return articles.filter(
            (article) => article.category === activeCategory,
        );
    }, [activeCategory, articles]);

    const featuredArticle = filteredArticles[0] ?? null;
    const remainingArticles = filteredArticles.slice(1);

    return (
        <HomeLayout>
            <Head title="Kabar &amp; Tips - Kossuma Bogor">
                <meta
                    name="description"
                    content="Kabar, artikel, dan tips kuliner halal serta penyimpanan makanan dari Kossuma Bogor."
                />
            </Head>

            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:gap-8 sm:px-6 lg:px-8">
                <div className="flex items-center justify-between rounded-xl border border-gray-100 bg-white px-4 py-3 shadow-2xs">
                    <Link
                        href={home()}
                        className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Kembali ke Beranda</span>
                    </Link>
                    <span className="text-xs font-medium text-gray-500">
                        Kabar &amp; Tips
                    </span>
                </div>

                <div className="flex flex-col gap-2">
                    <h1 className="text-2xl font-extrabold tracking-tight text-gray-900 sm:text-3xl">
                        Kabar &amp; Tips
                    </h1>
                    <p className="max-w-2xl text-sm font-normal text-gray-600">
                        Cerita kegiatan koperasi, panduan penyimpanan makanan
                        beku, serta inspirasi menu praktis untuk keluarga.
                    </p>
                </div>

                <div className="no-scrollbar flex items-center gap-5 overflow-x-auto border-b border-gray-200">
                    {categories.map((category) => {
                        const isActive = activeCategory === category;

                        return (
                            <button
                                key={category}
                                type="button"
                                onClick={() => setActiveCategory(category)}
                                className={`shrink-0 cursor-pointer border-b-2 pb-2.5 text-xs whitespace-nowrap transition-colors sm:text-sm ${
                                    isActive
                                        ? 'border-[#7D3394] font-semibold text-[#7D3394]'
                                        : 'border-transparent font-normal text-gray-600'
                                }`}
                            >
                                {category}
                            </button>
                        );
                    })}
                </div>

                {featuredArticle && (
                    <Link
                        href={showBlog({ slug: featuredArticle.slug })}
                        className="grid cursor-pointer grid-cols-1 items-center gap-6 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6 lg:grid-cols-12 lg:gap-8"
                    >
                        <div className="aspect-[16/10] w-full overflow-hidden rounded-xl bg-gray-200/80 lg:col-span-6">
                            {featuredArticle.imageUrl ? (
                                <img
                                    src={featuredArticle.imageUrl}
                                    alt={featuredArticle.title}
                                    className="h-full w-full object-cover"
                                />
                            ) : (
                                <div
                                    role="img"
                                    aria-label={featuredArticle.title}
                                    className="h-full w-full animate-pulse bg-gray-200/80"
                                />
                            )}
                        </div>

                        <div className="flex flex-col gap-3 lg:col-span-6">
                            <div className="flex flex-wrap items-center gap-2.5 text-xs text-gray-500">
                                <span className="rounded-full bg-[#F0E6F5] px-2.5 py-0.5 font-semibold text-[#7D3394]">
                                    {featuredArticle.category}
                                </span>
                                <span className="font-normal">
                                    {featuredArticle.date}
                                </span>
                                <span className="text-gray-300">•</span>
                                <span className="inline-flex items-center gap-1 font-normal">
                                    <Clock className="h-3.5 w-3.5" />
                                    {featuredArticle.readTime}
                                </span>
                            </div>

                            <h2 className="text-lg leading-snug font-bold text-gray-900 sm:text-2xl">
                                {featuredArticle.title}
                            </h2>

                            <p className="line-clamp-3 text-sm leading-relaxed font-normal text-gray-600">
                                {featuredArticle.excerpt}
                            </p>

                            <div className="flex items-center justify-between pt-2 text-xs">
                                <span className="font-normal text-gray-500">
                                    {featuredArticle.author}
                                </span>
                                <span className="font-semibold text-[#7D3394]">
                                    Baca selengkapnya
                                </span>
                            </div>
                        </div>
                    </Link>
                )}

                {remainingArticles.length > 0 && (
                    <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {remainingArticles.map((article) => (
                            <Link
                                key={article.id}
                                href={showBlog({ slug: article.slug })}
                                className="flex cursor-pointer flex-col justify-between gap-3"
                            >
                                <div className="flex flex-col gap-3">
                                    <div className="aspect-[16/10] w-full overflow-hidden rounded-xl bg-gray-200/80">
                                        {article.imageUrl ? (
                                            <img
                                                src={article.imageUrl}
                                                alt={article.title}
                                                loading="lazy"
                                                className="h-full w-full object-cover"
                                            />
                                        ) : (
                                            <div
                                                role="img"
                                                aria-label={article.title}
                                                className="h-full w-full animate-pulse bg-gray-200/80"
                                            />
                                        )}
                                    </div>

                                    <div className="flex items-center justify-between text-xs text-gray-500">
                                        <span className="rounded-full bg-[#F0E6F5] px-2.5 py-0.5 font-semibold text-[#7D3394]">
                                            {article.category}
                                        </span>
                                        <span className="inline-flex items-center gap-1 font-normal">
                                            <Clock className="h-3 w-3" />
                                            {article.readTime}
                                        </span>
                                    </div>

                                    <h3 className="line-clamp-2 text-base leading-snug font-bold text-gray-900">
                                        {article.title}
                                    </h3>

                                    <p className="line-clamp-3 text-xs leading-relaxed font-normal text-gray-600">
                                        {article.excerpt}
                                    </p>
                                </div>

                                <div className="flex items-center justify-between border-t border-gray-200 pt-2.5 text-xs font-normal text-gray-500">
                                    <span>{article.author}</span>
                                    <span className="inline-flex items-center gap-1">
                                        <Calendar className="h-3.5 w-3.5 text-gray-400" />
                                        {article.date}
                                    </span>
                                </div>
                            </Link>
                        ))}
                    </div>
                )}
            </div>
        </HomeLayout>
    );
}
