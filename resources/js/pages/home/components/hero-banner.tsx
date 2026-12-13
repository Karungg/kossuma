import { Link } from "@inertiajs/react";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { useCallback, useEffect, useRef, useState } from "react";

export interface HeroBannerSlide {
    id: string;
    imageUrl: string | null;
    alt: string;
    href?: string;
}

interface HeroBannerProps {
    banners?: HeroBannerSlide[];
    autoSlideIntervalMs?: number;
}

const DEFAULT_BANNERS: HeroBannerSlide[] = [
    {
        id: "banner-1",
        imageUrl: null,
        alt: "Banner promo Kossuma Bogor 1",
    },
    {
        id: "banner-2",
        imageUrl: null,
        alt: "Banner promo Kossuma Bogor 2",
    },
    {
        id: "banner-3",
        imageUrl: null,
        alt: "Banner promo Kossuma Bogor 3",
    },
];

export function HeroBanner({
    banners = DEFAULT_BANNERS,
    autoSlideIntervalMs = 5000,
}: HeroBannerProps) {
    const slides = banners.length > 0 ? banners : DEFAULT_BANNERS;
    const totalSlides = slides.length;
    const [activeIndex, setActiveIndex] = useState(0);
    const [isPaused, setIsPaused] = useState(false);
    const touchStartXRef = useRef<number | null>(null);

    const goToSlide = useCallback(
        (index: number) => {
            setActiveIndex((index + totalSlides) % totalSlides);
        },
        [totalSlides],
    );

    const goToPrevious = useCallback(() => {
        goToSlide(activeIndex - 1);
    }, [activeIndex, goToSlide]);

    const goToNext = useCallback(() => {
        goToSlide(activeIndex + 1);
    }, [activeIndex, goToSlide]);

    useEffect(() => {
        if (activeIndex >= totalSlides) {
            setActiveIndex(0);
        }
    }, [activeIndex, totalSlides]);

    useEffect(() => {
        if (totalSlides <= 1 || isPaused) {
            return;
        }

        const timer = window.setInterval(() => {
            if (document.visibilityState === "visible") {
                setActiveIndex((prev) => (prev + 1) % totalSlides);
            }
        }, autoSlideIntervalMs);

        return () => window.clearInterval(timer);
    }, [totalSlides, isPaused, autoSlideIntervalMs]);

    const handleTouchStart = (e: React.TouchEvent<HTMLElement>) => {
        touchStartXRef.current = e.touches[0]?.clientX ?? null;
        setIsPaused(true);
    };

    const handleTouchEnd = (e: React.TouchEvent<HTMLElement>) => {
        const startX = touchStartXRef.current;
        const endX = e.changedTouches[0]?.clientX ?? null;
        touchStartXRef.current = null;
        setIsPaused(false);

        if (startX === null || endX === null) {
            return;
        }

        const deltaX = startX - endX;

        if (Math.abs(deltaX) < 40) {
            return;
        }

        if (deltaX > 0) {
            goToNext();
        } else {
            goToPrevious();
        }
    };

    return (
        <section
            aria-roledescription="carousel"
            aria-label="Banner promo Kossuma Bogor"
            onMouseEnter={() => setIsPaused(true)}
            onMouseLeave={() => setIsPaused(false)}
            onFocus={() => setIsPaused(true)}
            onBlur={() => setIsPaused(false)}
            onTouchStart={handleTouchStart}
            onTouchEnd={handleTouchEnd}
            className="relative overflow-hidden rounded-xl bg-gray-100 sm:rounded-2xl"
        >
            <h1 className="sr-only">
                Kossuma Kota Bogor — Belanja Kuliner Halal dan Produk Pilihan
            </h1>

            <div
                className="flex transition-transform duration-500 ease-out"
                style={{ transform: `translateX(-${activeIndex * 100}%)` }}
            >
                {slides.map((slide, index) => {
                    const content = slide.imageUrl ? (
                        <img
                            src={slide.imageUrl}
                            alt={slide.alt}
                            loading={index === 0 ? "eager" : "lazy"}
                            className="aspect-[16/7] w-full object-cover sm:aspect-[3/1]"
                        />
                    ) : (
                        <div
                            role="img"
                            aria-label={slide.alt}
                            className="aspect-[16/7] w-full animate-pulse bg-gray-200/80 sm:aspect-[3/1]"
                        />
                    );

                    return (
                        <div key={slide.id} className="w-full shrink-0">
                            {slide.href ? (
                                <Link
                                    href={slide.href}
                                    className="block w-full cursor-pointer"
                                >
                                    {content}
                                </Link>
                            ) : (
                                content
                            )}
                        </div>
                    );
                })}
            </div>

            {totalSlides > 1 && (
                <>
                    <button
                        type="button"
                        onClick={goToPrevious}
                        aria-label="Banner sebelumnya"
                        className="absolute top-1/2 left-3 hidden h-9 w-9 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full bg-white/90 text-gray-700 shadow-xs sm:flex"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </button>

                    <button
                        type="button"
                        onClick={goToNext}
                        aria-label="Banner berikutnya"
                        className="absolute top-1/2 right-3 hidden h-9 w-9 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full bg-white/90 text-gray-700 shadow-xs sm:flex"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </button>

                    <div className="absolute bottom-3 left-1/2 flex -translate-x-1/2 items-center gap-1.5">
                        {slides.map((slide, index) => {
                            const isActive = index === activeIndex;

                            return (
                                <button
                                    key={slide.id}
                                    type="button"
                                    onClick={() => goToSlide(index)}
                                    aria-label={`Tampilkan banner ${index + 1}`}
                                    aria-current={isActive ? "true" : undefined}
                                    className={`h-1.5 cursor-pointer rounded-full transition-all duration-300 ${
                                        isActive
                                            ? "w-5 bg-[#7D3394]"
                                            : "w-1.5 bg-white/80"
                                    }`}
                                />
                            );
                        })}
                    </div>
                </>
            )}
        </section>
    );
}
