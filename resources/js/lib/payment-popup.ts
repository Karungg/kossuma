declare global {
    interface Window {
        snap?: {
            pay: (
                snapToken: string,
                options?: {
                    onSuccess?: (result: unknown) => void;
                    onPending?: (result: unknown) => void;
                    onError?: (result: unknown) => void;
                    onClose?: () => void;
                },
            ) => void;
        };
        loadJokulCheckout?: (paymentUrl: string) => void;
    }
}

export type PaymentPopupMode = 'iframe' | 'sdk';

export interface PaymentPopupCallbacks {
    onOpened?: () => void;
    onSuccess?: () => void;
    onPending?: () => void;
    onError?: () => void;
    onClose?: () => void;
}

export interface OpenPaymentPopupParams {
    provider: string;
    clientToken: string | null;
    redirectUrl: string | null;
    scriptUrl: string | null;
    clientKey: string | null;
    callbacks?: PaymentPopupCallbacks;
}

export interface OpenPaymentPopupResult {
    opened: boolean;
    managesLifecycle: boolean;
}

type PopupLauncher = (
    params: OpenPaymentPopupParams,
) => OpenPaymentPopupResult;

const SCRIPT_LOAD_TIMEOUT_MS = 10000;
const IFRAME_PROVIDERS = new Set(['doku']);
const loadedScripts = new Map<string, Promise<boolean>>();

export function resolvePopupMode(provider: string): PaymentPopupMode {
    const normalized = provider.trim().toLowerCase();

    return IFRAME_PROVIDERS.has(normalized) ? 'iframe' : 'sdk';
}

export function buildIframePaymentUrl(
    paymentUrl: string,
    provider: string,
): string {
    const normalizedProvider = provider.trim().toLowerCase();

    if (normalizedProvider !== 'doku') {
        return paymentUrl;
    }

    try {
        const parsed = new URL(paymentUrl);
        parsed.searchParams.set('view', 'iframe');

        return parsed.toString();
    } catch {
        const separator = paymentUrl.includes('?') ? '&' : '?';

        return `${paymentUrl}${separator}view=iframe`;
    }
}

function attachScriptListeners(
    script: HTMLScriptElement,
    scriptUrl: string,
): Promise<boolean> {
    return new Promise<boolean>((resolve) => {
        let settled = false;

        const finish = (ok: boolean) => {
            if (settled) {
                return;
            }

            settled = true;
            clearTimeout(timer);
            script.dataset.paymentScriptState = ok ? 'loaded' : 'error';

            if (!ok) {
                loadedScripts.delete(scriptUrl);
            }

            resolve(ok);
        };

        const timer = window.setTimeout(
            () => finish(false),
            SCRIPT_LOAD_TIMEOUT_MS,
        );

        script.addEventListener('load', () => finish(true), { once: true });
        script.addEventListener('error', () => finish(false), { once: true });
    });
}

function loadScript(
    scriptUrl: string,
    clientKey: string | null,
): Promise<boolean> {
    if (typeof document === 'undefined' || typeof window === 'undefined') {
        return Promise.resolve(false);
    }

    const existingPromise = loadedScripts.get(scriptUrl);

    if (existingPromise) {
        return existingPromise;
    }

    const existingTag = document.querySelector<HTMLScriptElement>(
        `script[src="${scriptUrl}"]`,
    );

    if (existingTag) {
        const state = existingTag.dataset.paymentScriptState;

        if (state === 'loading') {
            const pending = attachScriptListeners(existingTag, scriptUrl);
            loadedScripts.set(scriptUrl, pending);

            return pending;
        }

        existingTag.remove();
    }

    const script = document.createElement('script');
    script.src = scriptUrl;
    script.async = true;
    script.dataset.paymentScriptState = 'loading';

    if (clientKey) {
        script.setAttribute('data-client-key', clientKey);
    }

    const promise = attachScriptListeners(script, scriptUrl);
    loadedScripts.set(scriptUrl, promise);
    document.head.appendChild(script);

    return promise;
}

const POPUP_LAUNCHERS: Record<string, PopupLauncher> = {
    doku: ({ redirectUrl, callbacks }) => {
        if (
            typeof window === 'undefined' ||
            typeof window.loadJokulCheckout !== 'function' ||
            !redirectUrl
        ) {
            return { opened: false, managesLifecycle: false };
        }

        window.loadJokulCheckout(redirectUrl);
        callbacks?.onOpened?.();

        return { opened: true, managesLifecycle: false };
    },

    midtrans: ({ clientToken, callbacks }) => {
        if (
            typeof window === 'undefined' ||
            typeof window.snap?.pay !== 'function' ||
            !clientToken
        ) {
            return { opened: false, managesLifecycle: false };
        }

        window.snap.pay(clientToken, {
            onSuccess: () => callbacks?.onSuccess?.(),
            onPending: () => callbacks?.onPending?.(),
            onError: () => callbacks?.onError?.(),
            onClose: () => callbacks?.onClose?.(),
        });

        return { opened: true, managesLifecycle: true };
    },
};

export async function openPaymentPopup(
    params: OpenPaymentPopupParams,
): Promise<OpenPaymentPopupResult> {
    const providerKey = params.provider.trim().toLowerCase();
    const launcher = POPUP_LAUNCHERS[providerKey];

    if (!launcher) {
        return { opened: false, managesLifecycle: false };
    }

    const immediateAttempt = launcher(params);

    if (immediateAttempt.opened) {
        return immediateAttempt;
    }

    if (params.scriptUrl) {
        const loaded = await loadScript(params.scriptUrl, params.clientKey);

        if (loaded) {
            return launcher(params);
        }
    }

    return { opened: false, managesLifecycle: false };
}
