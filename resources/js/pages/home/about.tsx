import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { HomeLayout } from '@/layouts/home-layout';
import { home } from '@/routes';
import {
    ABOUT_HERO,
    ABOUT_HISTORY,
    ABOUT_TEAM,
    ABOUT_VISION_MISSION,
} from './data/about-content';

export default function About() {
    return (
        <HomeLayout>
            <Head title="Tentang Kami - Kossuma Bogor">
                <meta
                    name="description"
                    content="Sejarah, visi, misi, dan susunan pengurus Koperasi Usaha Persaudaraan Muslimah (Kossuma) Kota Bogor."
                />
            </Head>

            <div className="mx-auto flex w-full max-w-5xl flex-col gap-10 px-4 py-6 sm:gap-12 sm:px-6 lg:px-8">
                <div className="flex items-center justify-between rounded-xl border border-gray-100 bg-white px-4 py-3 shadow-2xs">
                    <Link
                        href={home()}
                        className="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        <span>Kembali ke Beranda</span>
                    </Link>
                    <span className="text-xs font-medium text-gray-500">
                        Tentang Kami
                    </span>
                </div>

                <section className="flex flex-col gap-6">
                    <div className="flex max-w-3xl flex-col gap-3">
                        <h1 className="text-2xl leading-tight font-extrabold tracking-tight text-gray-900 sm:text-4xl">
                            {ABOUT_HERO.title}
                        </h1>
                        <p className="text-sm leading-relaxed font-normal text-gray-600 sm:text-base">
                            {ABOUT_HERO.subtitle}
                        </p>
                    </div>

                    <div className="aspect-[16/7] w-full overflow-hidden rounded-2xl bg-gray-200/80">
                        {ABOUT_HERO.imageUrl ? (
                            <img
                                src={ABOUT_HERO.imageUrl}
                                alt={ABOUT_HERO.imageAlt}
                                className="h-full w-full object-cover"
                            />
                        ) : (
                            <div
                                role="img"
                                aria-label={ABOUT_HERO.imageAlt}
                                className="h-full w-full animate-pulse bg-gray-200/80"
                            />
                        )}
                    </div>
                </section>

                <section className="grid grid-cols-1 gap-6 border-t border-gray-200 pt-8 md:grid-cols-12 md:gap-10">
                    <div className="md:col-span-4">
                        <h2 className="text-lg font-bold text-gray-900 sm:text-xl">
                            {ABOUT_HISTORY.heading}
                        </h2>
                    </div>

                    <div className="flex flex-col gap-4 md:col-span-8">
                        {ABOUT_HISTORY.paragraphs.map((paragraph, index) => (
                            <p
                                key={index}
                                className="text-sm leading-relaxed font-normal text-gray-700 sm:text-base sm:leading-7"
                            >
                                {paragraph}
                            </p>
                        ))}
                    </div>
                </section>

                <section className="grid grid-cols-1 gap-8 border-t border-gray-200 pt-8 md:grid-cols-12 md:gap-10">
                    <div className="flex flex-col gap-3 md:col-span-5">
                        <h2 className="text-lg font-bold text-gray-900 sm:text-xl">
                            Visi
                        </h2>
                        <p className="text-base leading-relaxed font-normal text-gray-800 sm:text-lg">
                            {ABOUT_VISION_MISSION.vision}
                        </p>
                    </div>

                    <div className="flex flex-col gap-3 md:col-span-7">
                        <h2 className="text-lg font-bold text-gray-900 sm:text-xl">
                            Misi
                        </h2>
                        <ol className="flex flex-col gap-3">
                            {ABOUT_VISION_MISSION.missions.map(
                                (mission, index) => (
                                    <li
                                        key={index}
                                        className="flex items-start gap-3 text-sm leading-relaxed font-normal text-gray-700 sm:text-base"
                                    >
                                        <span className="mt-0.5 shrink-0 font-semibold text-[#7D3394] tabular-nums">
                                            {index + 1}.
                                        </span>
                                        <span>{mission}</span>
                                    </li>
                                ),
                            )}
                        </ol>
                    </div>
                </section>

                <section
                    id="pengurus"
                    className="flex scroll-mt-32 flex-col gap-6 border-t border-gray-200 pt-8 pb-4"
                >
                    <div className="flex flex-col gap-1">
                        <h2 className="text-lg font-bold text-gray-900 sm:text-xl">
                            Susunan Pengurus
                        </h2>
                        <p className="text-sm font-normal text-gray-600">
                            Pengurus Koperasi Usaha Persaudaraan Muslimah Kota
                            Bogor.
                        </p>
                    </div>

                    <div className="grid grid-cols-2 gap-6 sm:grid-cols-4">
                        {ABOUT_TEAM.map((member) => (
                            <div
                                key={member.id}
                                className="flex flex-col gap-3"
                            >
                                <div className="aspect-square w-full overflow-hidden rounded-xl bg-gray-200/80">
                                    {member.photoUrl ? (
                                        <img
                                            src={member.photoUrl}
                                            alt={member.name}
                                            loading="lazy"
                                            className="h-full w-full object-cover"
                                        />
                                    ) : (
                                        <div
                                            role="img"
                                            aria-label={`Foto ${member.name}`}
                                            className="h-full w-full animate-pulse bg-gray-200/80"
                                        />
                                    )}
                                </div>

                                <div className="flex flex-col gap-0.5">
                                    <span className="text-sm font-semibold text-gray-900">
                                        {member.name}
                                    </span>
                                    <span className="text-xs font-normal text-gray-500">
                                        {member.role}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </HomeLayout>
    );
}
