import { Head, setLayoutProps, useForm } from '@inertiajs/react';
import { Building2, Clock, MapPin, Save } from 'lucide-react';
import InputError from '@/components/input-error';
import {
    LocationPickerMap,
    type ResolvedMapAddress,
} from '@/components/maps/location-picker-map';
import { dashboard } from '@/routes/admin';
import {
    edit as editOfficeSettings,
    update as updateOfficeSettings,
} from '@/routes/admin/office-settings';
import type { OfficeSettingData } from './types';

interface AdminOfficeSettingsProps {
    officeSetting: OfficeSettingData;
}

export default function AdminOfficeSettingsPage({
    officeSetting,
}: AdminOfficeSettingsProps) {
    setLayoutProps({
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
            {
                title: 'Pengaturan Gerai',
                href: editOfficeSettings(),
            },
        ],
    });

    const { data, setData, put, processing, errors, isDirty } = useForm({
        name: officeSetting.name,
        phone: officeSetting.phone,
        province_name: officeSetting.provinceName,
        city_name: officeSetting.cityName,
        district_name: officeSetting.districtName,
        postal_code: officeSetting.postalCode,
        full_address: officeSetting.fullAddress,
        latitude: officeSetting.latitude,
        longitude: officeSetting.longitude,
        operating_hours: officeSetting.operatingHours,
    });

    const handleCoordinatesChange = (latitude: number, longitude: number) => {
        setData((previous) => ({
            ...previous,
            latitude,
            longitude,
        }));
    };

    const handleAddressResolved = (resolved: ResolvedMapAddress) => {
        setData((previous) => ({
            ...previous,
            latitude: resolved.latitude,
            longitude: resolved.longitude,
            province_name: resolved.provinceName || previous.province_name,
            city_name: resolved.cityName || previous.city_name,
            district_name: resolved.districtName || previous.district_name,
            postal_code: resolved.postalCode || previous.postal_code,
            full_address: resolved.fullAddress || previous.full_address,
        }));
    };

    const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        put(updateOfficeSettings.url(), {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Pengaturan Gerai - Kossuma Bogor" />

            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <h1 className="text-xl font-bold tracking-tight text-gray-900 sm:text-2xl">
                        Pengaturan Gerai &amp; Titik Jemput
                    </h1>
                    <p className="text-sm text-gray-500">
                        Kelola profil Head Office Kossuma Kota Bogor dan titik
                        koordinat asal pengiriman kurir serta pengambilan
                        langsung pelanggan.
                    </p>
                </div>

                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-6 rounded-2xl border border-gray-100 bg-white p-5 shadow-xs sm:p-6"
                >
                    <section className="flex flex-col gap-4">
                        <div className="flex items-center gap-2">
                            <Building2 className="h-4 w-4 text-[#7D3394]" />
                            <h2 className="text-base font-bold text-gray-900">
                                Profil Gerai Koperasi
                            </h2>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="office-name"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Nama Gerai / Head Office
                                </label>
                                <input
                                    id="office-name"
                                    type="text"
                                    value={data.name}
                                    onChange={(event) =>
                                        setData('name', event.target.value)
                                    }
                                    required
                                    placeholder="Kossuma Kota Bogor (Head Office)"
                                    data-test="office-name-input"
                                    className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="office-phone"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Nomor WhatsApp / Telepon Gerai
                                </label>
                                <input
                                    id="office-phone"
                                    type="tel"
                                    value={data.phone}
                                    onChange={(event) =>
                                        setData('phone', event.target.value)
                                    }
                                    required
                                    placeholder="0812xxxxxxxx"
                                    data-test="office-phone-input"
                                    className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                />
                                <InputError message={errors.phone} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <label
                                htmlFor="office-operating-hours"
                                className="inline-flex items-center gap-1.5 text-sm font-medium text-gray-800"
                            >
                                <Clock className="h-3.5 w-3.5 text-gray-500" />
                                <span>Jam Operasional Pengambilan &amp; Pengiriman</span>
                            </label>
                            <input
                                id="office-operating-hours"
                                type="text"
                                value={data.operating_hours}
                                onChange={(event) =>
                                    setData(
                                        'operating_hours',
                                        event.target.value,
                                    )
                                }
                                placeholder="Senin – Sabtu, 08:00 – 17:00 WIB"
                                data-test="office-operating-hours-input"
                                className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                            />
                            <InputError message={errors.operating_hours} />
                        </div>
                    </section>

                    <section className="flex flex-col gap-4 border-t border-gray-100 pt-5">
                        <div className="flex flex-col gap-0.5">
                            <div className="flex items-center gap-2">
                                <MapPin className="h-4 w-4 text-[#7D3394]" />
                                <h2 className="text-base font-bold text-gray-900">
                                    Pin Titik Jemput Kurir
                                </h2>
                            </div>
                            <p className="text-xs text-gray-500">
                                Titik ini digunakan sebagai lokasi asal ongkos
                                kirim kurir dan alamat panduan Ambil Sendiri di
                                Koperasi pada halaman checkout.
                            </p>
                        </div>

                        <LocationPickerMap
                            latitude={data.latitude}
                            longitude={data.longitude}
                            onCoordinatesChange={handleCoordinatesChange}
                            onAddressResolved={handleAddressResolved}
                            heightClassName="h-72 sm:h-80"
                            latitudeError={errors.latitude}
                            longitudeError={errors.longitude}
                        />
                    </section>

                    <section className="flex flex-col gap-4 border-t border-gray-100 pt-5">
                        <h2 className="text-base font-bold text-gray-900">
                            Detail Alamat Gerai
                        </h2>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="office-province"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Provinsi
                                </label>
                                <input
                                    id="office-province"
                                    type="text"
                                    value={data.province_name}
                                    onChange={(event) =>
                                        setData(
                                            'province_name',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    placeholder="Jawa Barat"
                                    data-test="office-province-input"
                                    className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                />
                                <InputError message={errors.province_name} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="office-city"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Kota / Kabupaten
                                </label>
                                <input
                                    id="office-city"
                                    type="text"
                                    value={data.city_name}
                                    onChange={(event) =>
                                        setData('city_name', event.target.value)
                                    }
                                    required
                                    placeholder="Kota Bogor"
                                    data-test="office-city-input"
                                    className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                />
                                <InputError message={errors.city_name} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="office-district"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Kecamatan
                                </label>
                                <input
                                    id="office-district"
                                    type="text"
                                    value={data.district_name}
                                    onChange={(event) =>
                                        setData(
                                            'district_name',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    placeholder="Bogor Tengah"
                                    data-test="office-district-input"
                                    className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                />
                                <InputError message={errors.district_name} />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <label
                                    htmlFor="office-postal"
                                    className="text-sm font-medium text-gray-800"
                                >
                                    Kode Pos
                                </label>
                                <input
                                    id="office-postal"
                                    type="text"
                                    inputMode="numeric"
                                    value={data.postal_code}
                                    onChange={(event) =>
                                        setData(
                                            'postal_code',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    placeholder="16114"
                                    data-test="office-postal-input"
                                    className="h-11 w-full rounded-xl border border-gray-200 px-3.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                                />
                                <InputError message={errors.postal_code} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-1.5">
                            <label
                                htmlFor="office-full-address"
                                className="text-sm font-medium text-gray-800"
                            >
                                Alamat Lengkap Gerai
                            </label>
                            <textarea
                                id="office-full-address"
                                rows={3}
                                value={data.full_address}
                                onChange={(event) =>
                                    setData('full_address', event.target.value)
                                }
                                required
                                placeholder="Nama jalan, nomor bangunan, kelurahan, patokan..."
                                data-test="office-full-address-input"
                                className="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm text-gray-900 focus:border-[#7D3394] focus:ring-2 focus:ring-[#7D3394]/20 focus:outline-none"
                            />
                            <InputError message={errors.full_address} />
                        </div>
                    </section>

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                        <p className="text-xs text-gray-500">
                            {isDirty
                                ? 'Ada perubahan yang belum disimpan.'
                                : 'Seluruh pengaturan gerai sudah tersimpan.'}
                        </p>

                        <button
                            type="submit"
                            disabled={processing}
                            data-test="office-save-button"
                            className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-[#7D3394] px-5 py-2.5 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Save className="h-4 w-4" />
                            <span>
                                {processing
                                    ? 'Menyimpan...'
                                    : 'Simpan Pengaturan Gerai'}
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </>
    );
}
