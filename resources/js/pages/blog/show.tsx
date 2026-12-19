import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calendar, Clock, Share2 } from 'lucide-react';
import { toast } from 'sonner';
import { HomeLayout } from '@/layouts/home-layout';
import { blog } from '@/routes';
import { show as showBlog } from '@/routes/blog';
import type { BlogShowPageProps } from './types';

export default function BlogShowPage({
    article,
    relatedArticles,
}: BlogShowPageProps) {
    const handleShare = async () => {
        try {
            await navigator.clipboard.writeText(window.location.href);
            toast.success('Tautan artikel berhasil disalin.');
        } catch {
            toast.error('Gagal menyalin tautan artikel.');
        }
    };

    return (
        <HomeLayout>
            <Head title={`${article.title} - Kabar & Tips`}>
                <meta name="description" content={article.excerpt} />
            </Head>

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 px-4 py-6 sm:gap-10 sm:px-6 lg:px-8">
                <div className="flex items-center justify-between gap-3 rounded-xl border border-gray-100 bg-white px-4 py-3 shadow-2xs">
                    <Link
                        href={blog()}
                        className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Kembali ke Kabar &amp; Tips</span>
                    </Link>
                    <span className="truncate text-xs font-medium text-gray-500">
                        {article.category}
                    </span>
                </div>

                <article className="flex flex-col gap-8">
                    <header className="flex w-full flex-col gap-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2.5 text-xs text-gray-500">
                                <span className="rounded-full bg-[#F0E6F5] px-2.5 py-0.5 font-semibold text-[#7D3394]">
                                    {article.category}
                                </span>
                                <span className="inline-flex items-center gap-1 font-normal">
                                    <Calendar className="h-3.5 w-3.5 text-gray-400" />
                                    {article.date}
                                </span>
                                <span className="text-gray-300">•</span>
                                <span className="inline-flex items-center gap-1 font-normal">
                                    <Clock className="h-3.5 w-3.5 text-gray-400" />
                                    {article.readTime}
                                </span>
                            </div>

                            <button
                                type="button"
                                onClick={() => void handleShare()}
                                className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-medium text-gray-700"
                            >
                                <Share2 className="h-3.5 w-3.5" />
                                <span>Bagikan</span>
                            </button>
                        </div>

                        <h1 className="text-2xl leading-tight font-extrabold tracking-tight text-gray-900 sm:text-4xl">
                            {article.title}
                        </h1>

                        <p className="text-sm leading-relaxed font-normal text-gray-600 sm:text-base">
                            {article.excerpt}
                        </p>

                        <span className="text-xs font-normal text-gray-500">
                            Oleh{' '}
                            <span className="font-medium text-gray-800">
                                {article.author}
                            </span>
                        </span>
                    </header>

                    <div className="aspect-[16/9] w-full overflow-hidden rounded-2xl bg-gray-200/80">
                        {article.imageUrl ? (
                            <img
                                src={article.imageUrl}
                                alt={article.title}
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

                    <div className="flex w-full flex-col gap-6">
                        {article.sections.map((section, sectionIndex) => (
                            <section
                                key={sectionIndex}
                                className="flex flex-col gap-3"
                            >
                                {section.heading && (
                                    <h2 className="pt-2 text-lg font-bold text-gray-900 sm:text-xl">
                                        {section.heading}
                                    </h2>
                                )}
                                {section.paragraphs.map(
                                    (paragraph, paragraphIndex) => (
                                        <p
                                            key={paragraphIndex}
                                            className="text-sm leading-7 font-normal text-gray-700 sm:text-base sm:leading-8"
                                        >
                                            {paragraph}
                                        </p>
                                    ),
                                )}
                            </section>
                        ))}
                    </div>
                </article>

                {relatedArticles.length > 0 && (
                    <section className="flex flex-col gap-6 border-t border-gray-200 pt-8 pb-4">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-lg font-bold text-gray-900 sm:text-xl">
                                Artikel Lainnya
                            </h2>
                            <Link
                                href={blog()}
                                className="cursor-pointer text-xs font-semibold text-[#7D3394] sm:text-sm"
                            >
                                Lihat semua
                            </Link>
                        </div>

                        <div className="grid grid-cols-1 gap-6 sm:grid-cols-3">
                            {relatedArticles.map((item) => (
                                <Link
                                    key={item.id}
                                    href={showBlog({ slug: item.slug })}
                                    className="flex cursor-pointer flex-col gap-2.5"
                                >
                                    <div className="aspect-[16/10] w-full overflow-hidden rounded-xl bg-gray-200/80">
                                        {item.imageUrl ? (
                                            <img
                                                src={item.imageUrl}
                                                alt={item.title}
                                                loading="lazy"
                                                className="h-full w-full object-cover"
                                            />
                                        ) : (
                                            <div
                                                role="img"
                                                aria-label={item.title}
                                                className="h-full w-full animate-pulse bg-gray-200/80"
                                            />
                                        )}
                                    </div>
                                    <span className="text-xs font-medium text-[#7D3394]">
                                        {item.category}
                                    </span>
                                    <h3 className="line-clamp-2 text-sm leading-snug font-bold text-gray-900">
                                        {item.title}
                                    </h3>
                                    <span className="text-xs font-normal text-gray-500">
                                        {item.date}
                                    </span>
                                </Link>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </HomeLayout>
    );
}
