import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { Crosshair, ExternalLink, Loader2, MapPin, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import {
    resolveLink as resolveMapLinkRoute,
    reverse as reverseLocation,
    search as searchLocations,
} from '@/routes/locations';

export interface ResolvedMapAddress {
    displayName: string;
    latitude: number;
    longitude: number;
    provinceName: string;
    cityName: string;
    districtName: string;
    postalCode: string;
    fullAddress: string;
}

type MapTileMode = 'street' | 'satellite';
type StatusTone = 'neutral' | 'success' | 'warning';

interface StatusNotice {
    tone: StatusTone;
    text: string;
}

interface BestGeolocationSample {
    latitude: number;
    longitude: number;
    accuracy: number;
}

interface LocationPickerMapProps {
    latitude: number;
    longitude: number;
    onCoordinatesChange: (latitude: number, longitude: number) => void;
    onAddressResolved?: (address: ResolvedMapAddress) => void;
    heightClassName?: string;
    latitudeError?: string;
    longitudeError?: string;
}

const DEFAULT_BOGOR_LATITUDE = -6.5971469;
const DEFAULT_BOGOR_LONGITUDE = 106.791889;
const TARGET_ACCURACY_METERS = 35;
const HIGH_ACCURACY_THRESHOLD_METERS = 50;
const AUTO_REVERSE_THRESHOLD_METERS = 100;
const LOW_ACCURACY_THRESHOLD_METERS = 300;
const GEOLOCATION_SAMPLE_WINDOW_MS = 8000;
const AUTOCOMPLETE_DEBOUNCE_MS = 450;

function normalizeCoordinate(value: number, fallback: number): number {
    if (!Number.isFinite(value)) {
        return fallback;
    }

    return Number(value.toFixed(7));
}

function isValidCoordinatePair(latitude: number, longitude: number): boolean {
    return (
        Number.isFinite(latitude) &&
        Number.isFinite(longitude) &&
        latitude >= -90 &&
        latitude <= 90 &&
        longitude >= -180 &&
        longitude <= 180
    );
}

function parseDirectCoordinates(
    input: string,
): { latitude: number; longitude: number } | null {
    const match = input
        .trim()
        .match(/^\s*(-?\d{1,2}\.\d+)\s*[,;\s]\s*(-?\d{1,3}\.\d+)\s*$/);

    if (!match) {
        return null;
    }

    const latitude = Number.parseFloat(match[1]);
    const longitude = Number.parseFloat(match[2]);

    if (!isValidCoordinatePair(latitude, longitude)) {
        return null;
    }

    return {
        latitude: normalizeCoordinate(latitude, DEFAULT_BOGOR_LATITUDE),
        longitude: normalizeCoordinate(longitude, DEFAULT_BOGOR_LONGITUDE),
    };
}

function isGoogleMapsUrl(input: string): boolean {
    const trimmed = input.trim();

    if (!/^https?:\/\//i.test(trimmed)) {
        return false;
    }

    try {
        const parsed = new URL(trimmed);
        const host = parsed.hostname.toLowerCase();

        return (
            host === 'maps.app.goo.gl' ||
            host === 'goo.gl' ||
            host === 'google.com' ||
            host === 'www.google.com' ||
            host === 'maps.google.com'
        );
    } catch {
        return false;
    }
}

function extractCoordinatesFromMapUrl(
    input: string,
): { latitude: number; longitude: number } | null {
    let decoded = input.trim();

    try {
        decoded = decodeURIComponent(decoded);
    } catch {
        decoded = input.trim();
    }

    const patterns = [
        /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/,
        /@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/,
        /[?&](?:q|ll|center|query)=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/,
    ];

    for (const pattern of patterns) {
        const match = decoded.match(pattern);

        if (!match) {
            continue;
        }

        const latitude = Number.parseFloat(match[1]);
        const longitude = Number.parseFloat(match[2]);

        if (isValidCoordinatePair(latitude, longitude)) {
            return {
                latitude: normalizeCoordinate(latitude, DEFAULT_BOGOR_LATITUDE),
                longitude: normalizeCoordinate(
                    longitude,
                    DEFAULT_BOGOR_LONGITUDE,
                ),
            };
        }
    }

    return null;
}

function createKossumaMarkerIcon(): L.DivIcon {
    return L.divIcon({
        className: 'kossuma-leaflet-pin',
        html: `<div style="width:32px;height:32px;display:flex;align-items:center;justify-content:center;filter:drop-shadow(0 3px 6px rgba(125,51,148,0.35));">
            <svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M16 2C9.92487 2 5 6.92487 5 13C5 20.5 16 30 16 30C16 30 27 20.5 27 13C27 6.92487 22.0751 2 16 2Z" fill="#7D3394" stroke="#FFFFFF" stroke-width="2.2"/>
                <circle cx="16" cy="12.5" r="4.2" fill="#FFFFFF"/>
            </svg>
        </div>`,
        iconSize: [32, 32],
        iconAnchor: [16, 30],
    });
}

export function LocationPickerMap({
    latitude,
    longitude,
    onCoordinatesChange,
    onAddressResolved,
    heightClassName = 'h-60 sm:h-64',
    latitudeError,
    longitudeError,
}: LocationPickerMapProps) {
    const safeLat = normalizeCoordinate(latitude, DEFAULT_BOGOR_LATITUDE);
    const safeLng = normalizeCoordinate(longitude, DEFAULT_BOGOR_LONGITUDE);

    const mapContainerRef = useRef<HTMLDivElement | null>(null);
    const mapInstanceRef = useRef<L.Map | null>(null);
    const markerRef = useRef<L.Marker | null>(null);
    const streetLayerRef = useRef<L.TileLayer | null>(null);
    const satelliteLayerRef = useRef<L.TileLayer | null>(null);
    const satelliteLabelsLayerRef = useRef<L.TileLayer | null>(null);
    const accuracyCircleRef = useRef<L.Circle | null>(null);
    const watchIdRef = useRef<number | null>(null);
    const watchTimerRef = useRef<number | null>(null);
    const bestSampleRef = useRef<BestGeolocationSample | null>(null);
    const searchAbortRef = useRef<AbortController | null>(null);
    const skipNextAutocompleteRef = useRef(false);

    const onCoordinatesChangeRef = useRef(onCoordinatesChange);
    onCoordinatesChangeRef.current = onCoordinatesChange;
    const onAddressResolvedRef = useRef(onAddressResolved);
    onAddressResolvedRef.current = onAddressResolved;

    const [tileMode, setTileMode] = useState<MapTileMode>('street');
    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState<ResolvedMapAddress[]>(
        [],
    );
    const [isSearching, setIsSearching] = useState(false);
    const [isReversing, setIsReversing] = useState(false);
    const [isLocating, setIsLocating] = useState(false);
    const [statusNotice, setStatusNotice] = useState<StatusNotice | null>(null);

    const clearAccuracyCircle = () => {
        if (accuracyCircleRef.current && mapInstanceRef.current) {
            mapInstanceRef.current.removeLayer(accuracyCircleRef.current);
            accuracyCircleRef.current = null;
        }
    };

    const drawAccuracyCircle = (
        targetLat: number,
        targetLng: number,
        accuracyMeters: number,
    ) => {
        const map = mapInstanceRef.current;

        if (!map) {
            return;
        }

        clearAccuracyCircle();

        const circleColor =
            accuracyMeters <= HIGH_ACCURACY_THRESHOLD_METERS
                ? '#059669'
                : accuracyMeters <= LOW_ACCURACY_THRESHOLD_METERS
                  ? '#7D3394'
                  : '#D97706';

        const circle = L.circle([targetLat, targetLng], {
            radius: Math.max(accuracyMeters, 15),
            color: circleColor,
            weight: 1.5,
            fillColor: circleColor,
            fillOpacity: 0.14,
            interactive: false,
        }).addTo(map);

        accuracyCircleRef.current = circle;

        if (accuracyMeters > LOW_ACCURACY_THRESHOLD_METERS) {
            map.fitBounds(circle.getBounds(), {
                padding: [24, 24],
                maxZoom: 15,
            });
        } else if (accuracyMeters <= HIGH_ACCURACY_THRESHOLD_METERS) {
            map.setView([targetLat, targetLng], 18, { animate: true });
        } else {
            map.setView([targetLat, targetLng], 17, { animate: true });
        }
    };

    const stopGeolocationWatch = () => {
        if (watchTimerRef.current !== null) {
            window.clearTimeout(watchTimerRef.current);
            watchTimerRef.current = null;
        }

        if (
            watchIdRef.current !== null &&
            typeof navigator !== 'undefined' &&
            navigator.geolocation
        ) {
            navigator.geolocation.clearWatch(watchIdRef.current);
            watchIdRef.current = null;
        }
    };

    const fetchAndApplyReverseAddress = async (
        targetLat: number,
        targetLng: number,
        successText: string,
    ) => {
        setIsReversing(true);

        try {
            const response = await fetch(
                reverseLocation.url({
                    query: {
                        latitude: targetLat,
                        longitude: targetLng,
                    },
                }),
                {
                    headers: {
                        Accept: 'application/json',
                    },
                },
            );

            if (!response.ok) {
                setStatusNotice({
                    tone: 'neutral',
                    text: 'Titik peta diperbarui. Lengkapi detail alamat secara manual.',
                });
                return;
            }

            const payload = (await response.json()) as {
                location?: ResolvedMapAddress | null;
            };

            if (!payload.location) {
                setStatusNotice({
                    tone: 'neutral',
                    text: 'Titik peta diperbarui. Lengkapi detail alamat secara manual.',
                });
                return;
            }

            onAddressResolvedRef.current?.({
                ...payload.location,
                latitude: targetLat,
                longitude: targetLng,
            });
            setStatusNotice({
                tone: 'success',
                text: successText,
            });
        } catch {
            setStatusNotice({
                tone: 'neutral',
                text: 'Titik peta diperbarui. Lengkapi detail alamat secara manual.',
            });
        } finally {
            setIsReversing(false);
        }
    };

    useEffect(() => {
        const container = mapContainerRef.current;

        if (!container || mapInstanceRef.current) {
            return;
        }

        const map = L.map(container, {
            center: [safeLat, safeLng],
            zoom: 16,
            scrollWheelZoom: false,
        });

        const streetLayer = L.tileLayer(
            'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            },
        );

        const satelliteLayer = L.tileLayer(
            'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
            {
                maxZoom: 19,
                attribution: '&copy; Esri World Imagery',
            },
        );

        const satelliteLabelsLayer = L.tileLayer(
            'https://services.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
            {
                maxZoom: 19,
                opacity: 0.9,
            },
        );

        streetLayer.addTo(map);
        streetLayerRef.current = streetLayer;
        satelliteLayerRef.current = satelliteLayer;
        satelliteLabelsLayerRef.current = satelliteLabelsLayer;

        const marker = L.marker([safeLat, safeLng], {
            draggable: true,
            icon: createKossumaMarkerIcon(),
        }).addTo(map);

        marker.on('dragend', () => {
            const position = marker.getLatLng();
            clearAccuracyCircle();
            onCoordinatesChangeRef.current(
                normalizeCoordinate(position.lat, DEFAULT_BOGOR_LATITUDE),
                normalizeCoordinate(position.lng, DEFAULT_BOGOR_LONGITUDE),
            );
            setStatusNotice({
                tone: 'neutral',
                text: 'Titik peta diperbarui.',
            });
        });

        map.on('click', (event: L.LeafletMouseEvent) => {
            const nextLat = normalizeCoordinate(
                event.latlng.lat,
                DEFAULT_BOGOR_LATITUDE,
            );
            const nextLng = normalizeCoordinate(
                event.latlng.lng,
                DEFAULT_BOGOR_LONGITUDE,
            );
            clearAccuracyCircle();
            marker.setLatLng([nextLat, nextLng]);
            onCoordinatesChangeRef.current(nextLat, nextLng);
            setStatusNotice({
                tone: 'neutral',
                text: 'Titik peta diperbarui.',
            });
        });

        mapInstanceRef.current = map;
        markerRef.current = marker;

        const resizeObserver = new ResizeObserver(() => {
            map.invalidateSize();
        });
        resizeObserver.observe(container);

        const invalidateTimer = window.setTimeout(() => {
            map.invalidateSize();
        }, 180);

        return () => {
            stopGeolocationWatch();
            searchAbortRef.current?.abort();
            window.clearTimeout(invalidateTimer);
            resizeObserver.disconnect();
            map.remove();
            mapInstanceRef.current = null;
            markerRef.current = null;
            streetLayerRef.current = null;
            satelliteLayerRef.current = null;
            satelliteLabelsLayerRef.current = null;
            accuracyCircleRef.current = null;
        };
    }, []);

    useEffect(() => {
        const map = mapInstanceRef.current;
        const streetLayer = streetLayerRef.current;
        const satelliteLayer = satelliteLayerRef.current;
        const satelliteLabelsLayer = satelliteLabelsLayerRef.current;

        if (!map || !streetLayer || !satelliteLayer || !satelliteLabelsLayer) {
            return;
        }

        if (tileMode === 'satellite') {
            if (map.hasLayer(streetLayer)) {
                map.removeLayer(streetLayer);
            }
            if (!map.hasLayer(satelliteLayer)) {
                satelliteLayer.addTo(map);
            }
            if (!map.hasLayer(satelliteLabelsLayer)) {
                satelliteLabelsLayer.addTo(map);
            }
        } else {
            if (map.hasLayer(satelliteLayer)) {
                map.removeLayer(satelliteLayer);
            }
            if (map.hasLayer(satelliteLabelsLayer)) {
                map.removeLayer(satelliteLabelsLayer);
            }
            if (!map.hasLayer(streetLayer)) {
                streetLayer.addTo(map);
            }
        }
    }, [tileMode]);

    useEffect(() => {
        const map = mapInstanceRef.current;
        const marker = markerRef.current;

        if (!map || !marker) {
            return;
        }

        const current = marker.getLatLng();
        const hasMoved =
            Math.abs(current.lat - safeLat) > 0.000001 ||
            Math.abs(current.lng - safeLng) > 0.000001;

        if (hasMoved) {
            marker.setLatLng([safeLat, safeLng]);
            if (!accuracyCircleRef.current) {
                map.setView([safeLat, safeLng], Math.max(map.getZoom(), 16), {
                    animate: true,
                });
            }
        }
    }, [safeLat, safeLng]);

    useEffect(() => {
        if (skipNextAutocompleteRef.current) {
            skipNextAutocompleteRef.current = false;
            return;
        }

        const trimmed = searchQuery.trim();

        if (
            trimmed.length < 3 ||
            parseDirectCoordinates(trimmed) !== null ||
            isGoogleMapsUrl(trimmed)
        ) {
            searchAbortRef.current?.abort();
            if (trimmed.length < 3) {
                setSearchResults([]);
            }
            return;
        }

        const timer = window.setTimeout(() => {
            void runPlaceSearch(trimmed, true);
        }, AUTOCOMPLETE_DEBOUNCE_MS);

        return () => {
            window.clearTimeout(timer);
        };
    }, [searchQuery]);

    const applyDirectPinCoordinates = async (
        targetLat: number,
        targetLng: number,
        successText: string,
    ) => {
        clearAccuracyCircle();
        onCoordinatesChange(targetLat, targetLng);
        mapInstanceRef.current?.setView([targetLat, targetLng], 18, {
            animate: true,
        });
        setSearchResults([]);

        if (onAddressResolvedRef.current) {
            await fetchAndApplyReverseAddress(
                targetLat,
                targetLng,
                successText,
            );
        } else {
            setStatusNotice({
                tone: 'success',
                text: successText,
            });
        }
    };

    const resolveExternalMapLink = async (url: string) => {
        setIsSearching(true);
        setSearchResults([]);
        setStatusNotice({
            tone: 'neutral',
            text: 'Membaca lokasi dari link Google Maps...',
        });

        try {
            const response = await fetch(
                resolveMapLinkRoute.url({ query: { url } }),
                {
                    headers: {
                        Accept: 'application/json',
                    },
                },
            );

            if (!response.ok) {
                setStatusNotice({
                    tone: 'warning',
                    text: 'Link Google Maps tidak dapat dibaca. Coba cari nama jalan atau geser pin di peta.',
                });
                return;
            }

            const payload = (await response.json()) as {
                location?: ResolvedMapAddress | null;
            };

            if (!payload.location) {
                setStatusNotice({
                    tone: 'warning',
                    text: 'Lokasi tidak ditemukan pada link tersebut. Pastikan berasal dari tombol Bagikan di Google Maps.',
                });
                return;
            }

            const nextLat = normalizeCoordinate(
                payload.location.latitude,
                DEFAULT_BOGOR_LATITUDE,
            );
            const nextLng = normalizeCoordinate(
                payload.location.longitude,
                DEFAULT_BOGOR_LONGITUDE,
            );

            clearAccuracyCircle();
            onCoordinatesChange(nextLat, nextLng);
            onAddressResolvedRef.current?.({
                ...payload.location,
                latitude: nextLat,
                longitude: nextLng,
            });
            mapInstanceRef.current?.setView([nextLat, nextLng], 18, {
                animate: true,
            });
            setStatusNotice({
                tone: 'success',
                text: 'Lokasi berhasil diambil dari link Google Maps.',
            });
        } catch {
            setStatusNotice({
                tone: 'warning',
                text: 'Gagal membaca link Google Maps. Silakan cari nama jalan atau geser pin di peta.',
            });
        } finally {
            setIsSearching(false);
        }
    };

    const runPlaceSearch = async (trimmed: string, silentWhenEmpty: boolean) => {
        searchAbortRef.current?.abort();
        const controller = new AbortController();
        searchAbortRef.current = controller;

        setIsSearching(true);

        if (!silentWhenEmpty) {
            setStatusNotice(null);
        }

        try {
            const response = await fetch(
                searchLocations.url({ query: { q: trimmed } }),
                {
                    headers: {
                        Accept: 'application/json',
                    },
                    signal: controller.signal,
                },
            );

            if (!response.ok) {
                if (!silentWhenEmpty) {
                    setStatusNotice({
                        tone: 'warning',
                        text: 'Pencarian sedang sibuk. Silakan geser pin langsung di peta.',
                    });
                }
                return;
            }

            const payload = (await response.json()) as {
                results?: ResolvedMapAddress[];
            };
            const items = Array.isArray(payload.results) ? payload.results : [];

            setSearchResults(items);

            if (items.length === 0 && !silentWhenEmpty) {
                setStatusNotice({
                    tone: 'neutral',
                    text: 'Lokasi tidak ditemukan. Coba kata kunci lain atau geser pin di peta.',
                });
            }
        } catch (error) {
            if (error instanceof DOMException && error.name === 'AbortError') {
                return;
            }

            if (!silentWhenEmpty) {
                setStatusNotice({
                    tone: 'warning',
                    text: 'Gagal terhubung ke pencarian lokasi. Silakan geser pin di peta.',
                });
            }
        } finally {
            if (searchAbortRef.current === controller) {
                setIsSearching(false);
            }
        }
    };

    const handleSearch = async (rawInput?: string) => {
        const trimmed = (rawInput ?? searchQuery).trim();

        const directCoordinates = parseDirectCoordinates(trimmed);

        if (directCoordinates !== null) {
            await applyDirectPinCoordinates(
                directCoordinates.latitude,
                directCoordinates.longitude,
                'Lokasi berhasil diterapkan.',
            );
            return;
        }

        if (isGoogleMapsUrl(trimmed)) {
            const inlineCoordinates = extractCoordinatesFromMapUrl(trimmed);

            if (inlineCoordinates !== null) {
                await applyDirectPinCoordinates(
                    inlineCoordinates.latitude,
                    inlineCoordinates.longitude,
                    'Lokasi berhasil diambil dari link Google Maps.',
                );
                return;
            }

            await resolveExternalMapLink(trimmed);
            return;
        }

        if (trimmed.length < 3) {
            setStatusNotice({
                tone: 'neutral',
                text: 'Ketik minimal 3 huruf untuk mencari lokasi.',
            });
            return;
        }

        await runPlaceSearch(trimmed, false);
    };

    const handleSelectSuggestion = (item: ResolvedMapAddress) => {
        const nextLat = normalizeCoordinate(
            item.latitude,
            DEFAULT_BOGOR_LATITUDE,
        );
        const nextLng = normalizeCoordinate(
            item.longitude,
            DEFAULT_BOGOR_LONGITUDE,
        );

        clearAccuracyCircle();
        skipNextAutocompleteRef.current = true;
        setSearchQuery(item.displayName);
        setSearchResults([]);
        onCoordinatesChange(nextLat, nextLng);
        onAddressResolvedRef.current?.({
            ...item,
            latitude: nextLat,
            longitude: nextLng,
        });
        mapInstanceRef.current?.setView([nextLat, nextLng], 17, {
            animate: true,
        });
        setStatusNotice({
            tone: 'success',
            text: 'Lokasi dan alamat berhasil diperbarui.',
        });
    };

    const handleReverseGeocode = async () => {
        await fetchAndApplyReverseAddress(
            safeLat,
            safeLng,
            'Alamat berhasil diisi dari titik peta.',
        );
    };

    const finalizeBestGeolocationSample = () => {
        stopGeolocationWatch();
        setIsLocating(false);

        const best = bestSampleRef.current;
        bestSampleRef.current = null;

        if (!best) {
            setStatusNotice({
                tone: 'warning',
                text: 'Lokasi belum dapat dideteksi. Cari nama jalan atau geser pin di peta.',
            });
            return;
        }

        onCoordinatesChange(best.latitude, best.longitude);
        drawAccuracyCircle(best.latitude, best.longitude, best.accuracy);

        if (best.accuracy <= HIGH_ACCURACY_THRESHOLD_METERS) {
            if (onAddressResolvedRef.current) {
                void fetchAndApplyReverseAddress(
                    best.latitude,
                    best.longitude,
                    'Lokasi dan alamat berhasil diterapkan.',
                );
            } else {
                setStatusNotice({
                    tone: 'success',
                    text: 'Lokasi ditemukan.',
                });
            }

            return;
        }

        if (best.accuracy <= LOW_ACCURACY_THRESHOLD_METERS) {
            if (
                best.accuracy <= AUTO_REVERSE_THRESHOLD_METERS &&
                onAddressResolvedRef.current
            ) {
                void fetchAndApplyReverseAddress(
                    best.latitude,
                    best.longitude,
                    'Lokasi perkiraan diterapkan. Geser pin bila belum pas.',
                );
            } else {
                setStatusNotice({
                    tone: 'neutral',
                    text: 'Lokasi perkiraan diterapkan. Geser pin bila belum pas.',
                });
            }

            return;
        }

        setStatusNotice({
            tone: 'warning',
            text: 'Lokasi otomatis kurang tepat. Cari nama jalan atau geser pin di peta agar sesuai.',
        });
    };

    const handleCancelGeolocation = () => {
        stopGeolocationWatch();
        bestSampleRef.current = null;
        setIsLocating(false);
        setStatusNotice({
            tone: 'neutral',
            text: 'Deteksi lokasi dibatalkan.',
        });
    };

    const handleUseCurrentLocation = () => {
        if (typeof navigator === 'undefined' || !navigator.geolocation) {
            setStatusNotice({
                tone: 'warning',
                text: 'Browser Anda belum mendukung deteksi lokasi otomatis. Cari nama jalan atau geser pin di peta.',
            });
            return;
        }

        if (isLocating) {
            handleCancelGeolocation();
            return;
        }

        stopGeolocationWatch();
        bestSampleRef.current = null;
        setIsLocating(true);
        setStatusNotice({
            tone: 'neutral',
            text: 'Mencari lokasi Anda...',
        });

        watchTimerRef.current = window.setTimeout(() => {
            finalizeBestGeolocationSample();
        }, GEOLOCATION_SAMPLE_WINDOW_MS);

        watchIdRef.current = navigator.geolocation.watchPosition(
            (position) => {
                const candidate: BestGeolocationSample = {
                    latitude: normalizeCoordinate(
                        position.coords.latitude,
                        DEFAULT_BOGOR_LATITUDE,
                    ),
                    longitude: normalizeCoordinate(
                        position.coords.longitude,
                        DEFAULT_BOGOR_LONGITUDE,
                    ),
                    accuracy: Number.isFinite(position.coords.accuracy)
                        ? position.coords.accuracy
                        : 9999,
                };

                if (
                    bestSampleRef.current === null ||
                    candidate.accuracy < bestSampleRef.current.accuracy
                ) {
                    bestSampleRef.current = candidate;
                }

                if (candidate.accuracy <= TARGET_ACCURACY_METERS) {
                    finalizeBestGeolocationSample();
                }
            },
            (error) => {
                if (bestSampleRef.current !== null) {
                    finalizeBestGeolocationSample();
                    return;
                }

                stopGeolocationWatch();
                setIsLocating(false);

                if (error.code === error.PERMISSION_DENIED) {
                    setStatusNotice({
                        tone: 'warning',
                        text: 'Izin lokasi belum aktif. Cari nama jalan atau geser pin di peta.',
                    });
                    return;
                }

                setStatusNotice({
                    tone: 'warning',
                    text: 'Lokasi belum dapat dideteksi. Cari nama jalan atau geser pin di peta.',
                });
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 0,
            },
        );
    };

    const googleMapsUrl = `https://www.google.com/maps?q=${safeLat},${safeLng}`;
    const coordinateError = latitudeError || longitudeError;

    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-col gap-2 sm:flex-row">
                <div className="relative flex-1">
                    <Search className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-gray-400" />
                    <input
                        type="text"
                        value={searchQuery}
                        onChange={(event) => setSearchQuery(event.target.value)}
                        onPaste={(event) => {
                            const pasted =
                                event.clipboardData.getData('text').trim();
                            if (
                                parseDirectCoordinates(pasted) !== null ||
                                isGoogleMapsUrl(pasted)
                            ) {
                                event.preventDefault();
                                skipNextAutocompleteRef.current = true;
                                setSearchQuery(pasted);
                                void handleSearch(pasted);
                            }
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                void handleSearch();
                            }
                        }}
                        placeholder="Cari nama jalan, perumahan, atau tempel link Google Maps..."
                        data-test="map-search-input"
                        className="h-10 w-full rounded-xl border border-gray-200 bg-white pr-3.5 pl-10 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                    />
                </div>
                <button
                    type="button"
                    disabled={isSearching}
                    onClick={() => void handleSearch()}
                    data-test="map-search-button"
                    className="inline-flex h-10 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-[#F0E6F5] px-4 text-xs font-bold text-[#7D3394] disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {isSearching ? (
                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                    ) : (
                        <Search className="h-3.5 w-3.5" />
                    )}
                    <span>Cari Lokasi</span>
                </button>
            </div>

            {searchResults.length > 0 && (
                <div className="divide-y divide-gray-100 overflow-hidden rounded-xl border border-gray-200 bg-white">
                    {searchResults.map((item, index) => (
                        <button
                            key={`${item.latitude}-${item.longitude}-${index}`}
                            type="button"
                            onClick={() => handleSelectSuggestion(item)}
                            className="flex w-full cursor-pointer items-start gap-2.5 px-3.5 py-2.5 text-left text-xs text-gray-700"
                        >
                            <MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[#7D3394]" />
                            <span className="line-clamp-2 leading-relaxed">
                                {item.displayName}
                            </span>
                        </button>
                    ))}
                </div>
            )}

            <div className="relative overflow-hidden rounded-xl border border-gray-200 bg-gray-100">
                <div
                    ref={mapContainerRef}
                    data-test="leaflet-location-map"
                    className={`z-0 w-full ${heightClassName}`}
                />

                <div className="absolute top-2.5 right-2.5 z-[400] inline-flex items-center gap-1 rounded-xl border border-gray-200 bg-white/95 p-1 shadow-xs">
                    <button
                        type="button"
                        onClick={() => setTileMode('street')}
                        data-test="map-layer-street"
                        className={`cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium ${
                            tileMode === 'street'
                                ? 'bg-[#7D3394] font-bold text-white'
                                : 'text-gray-700'
                        }`}
                    >
                        Peta Jalan
                    </button>
                    <button
                        type="button"
                        onClick={() => setTileMode('satellite')}
                        data-test="map-layer-satellite"
                        className={`cursor-pointer rounded-lg px-2.5 py-1 text-xs font-medium ${
                            tileMode === 'satellite'
                                ? 'bg-[#7D3394] font-bold text-white'
                                : 'text-gray-700'
                        }`}
                    >
                        Satelit
                    </button>
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={handleUseCurrentLocation}
                        data-test="map-use-current-location"
                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-[#E2C9EB] bg-[#F0E6F5] px-3 py-1.5 text-xs font-bold text-[#7D3394]"
                    >
                        {isLocating ? (
                            <>
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                <span>Mencari... (Batal)</span>
                            </>
                        ) : (
                            <>
                                <Crosshair className="h-3.5 w-3.5" />
                                <span>Gunakan Lokasi Saya</span>
                            </>
                        )}
                    </button>

                    {onAddressResolved && (
                        <button
                            type="button"
                            disabled={isReversing}
                            onClick={() => void handleReverseGeocode()}
                            data-test="map-reverse-geocode"
                            className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 disabled:cursor-not-allowed disabled:opacity-60"
                        >
                            {isReversing && (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            )}
                            <span>Isi Alamat dari Peta</span>
                        </button>
                    )}
                </div>

                <a
                    href={googleMapsUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex cursor-pointer items-center gap-1 text-xs font-medium text-[#7D3394]"
                >
                    <span>Lihat di Google Maps</span>
                    <ExternalLink className="h-3.5 w-3.5" />
                </a>
            </div>

            {statusNotice && (
                <p
                    data-test="map-status-notice"
                    className={`text-xs ${
                        statusNotice.tone === 'warning'
                            ? 'text-amber-700'
                            : statusNotice.tone === 'success'
                              ? 'text-emerald-700'
                              : 'text-gray-500'
                    }`}
                >
                    {statusNotice.text}
                </p>
            )}

            <InputError message={coordinateError} />
        </div>
    );
}
