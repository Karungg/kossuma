import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const [confirmLogoutOpen, setConfirmLogoutOpen] = useState(false);
    const [isLoggingOut, setIsLoggingOut] = useState(false);

    const handleConfirmLogout = () => {
        setIsLoggingOut(true);
        router.post(
            logout.url(),
            {},
            {
                onFinish: () => {
                    setIsLoggingOut(false);
                    setConfirmLogoutOpen(false);
                },
            },
        );
    };

    return (
        <>
            <Head title="Verifikasi Email" />

            {status === 'verification-link-sent' && (
                <div className="mb-5 rounded-xl border border-green-200 bg-green-50 p-3.5 text-center text-sm font-medium text-green-700">
                    Tautan verifikasi baru telah berhasil dikirim ke alamat
                    email yang Anda daftarkan.
                </div>
            )}

            <Form {...send.form()} className="space-y-4 text-center">
                {({ processing }) => (
                    <>
                        <Button
                            disabled={processing}
                            className="h-11 w-full cursor-pointer rounded-xl bg-[#7D3394] text-sm font-medium text-white shadow-none transition-colors hover:bg-[#6c2b81]"
                        >
                            {processing && <Spinner className="mr-2" />}
                            Kirim Ulang Email Verifikasi
                        </Button>

                        <div className="pt-2">
                            <button
                                type="button"
                                onClick={() => setConfirmLogoutOpen(true)}
                                className="cursor-pointer text-sm font-medium text-gray-500"
                            >
                                Keluar dari Akun
                            </button>
                        </div>
                    </>
                )}
            </Form>

            <ConfirmDialog
                open={confirmLogoutOpen}
                onOpenChange={setConfirmLogoutOpen}
                title="Keluar dari Akun?"
                description="Anda perlu masuk kembali untuk menyelesaikan verifikasi email."
                confirmLabel="Ya, Keluar"
                variant="destructive"
                processing={isLoggingOut}
                onConfirm={handleConfirmLogout}
            />
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verifikasi Email',
    description:
        'Mohon verifikasi alamat email Anda dengan mengeklik tautan yang baru saja kami kirimkan.',
};
