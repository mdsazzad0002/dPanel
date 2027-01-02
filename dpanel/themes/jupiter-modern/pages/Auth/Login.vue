<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';

const { GuestLayout } = window.DPanel.layouts;
const { t } = useI18n();

const props = defineProps({
    canResetPassword: { type: Boolean, default: false },
    status: { type: String, default: '' },
    locationMode: { type: String, default: 'ask' },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);
const askLocation = props.locationMode !== 'off';
const locationRequired = props.locationMode === 'required';
const locating = ref(false);

const readDeviceLocation = () => new Promise((resolve, reject) => {
    if (typeof window === 'undefined' || !('geolocation' in navigator)) {
        reject(new Error(t('ui.location.unsupported')));
        return;
    }
    const errorKeys = { 1: 'blocked', 2: 'unavailable', 3: 'timeout' };
    navigator.geolocation.getCurrentPosition(
        (pos) => resolve({
            device_latitude: pos.coords.latitude,
            device_longitude: pos.coords.longitude,
            device_accuracy: Math.round(pos.coords.accuracy),
        }),
        (err) => reject(new Error(
            err.code === 1 && !window.isSecureContext
                ? t('ui.location.needsHttps')
                : t(errorKeys[err.code] ? `ui.location.errors.${errorKeys[err.code]}` : 'ui.location.failed'),
        )),
        { enableHighAccuracy: true, timeout: 20000, maximumAge: 60000 },
    );
});

const submit = async () => {
    if (form.processing) return;

    form.clearErrors();
    form.processing = true;
    let navigating = false;

    let location = {};
    if (askLocation) {
        locating.value = true;
        try {
            location = await readDeviceLocation();
        } catch (error) {
            if (locationRequired) {
                form.setError('location', error.message);
                form.processing = false;
                return;
            }
        } finally {
            locating.value = false;
        }
    }

    try {
        const response = await window.axios.post('/login', { ...form.data(), ...location }, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const target = response?.data?.redirect;
        if (typeof target !== 'string' || target === '') {
            form.setError('email', t('auth.login.noRedirect'));
            return;
        }

        navigating = true;
        router.visit(target, {
            replace: true,
            onFinish: () => {
                form.processing = false;
                form.reset('password');
            },
        });
        return;
    } catch (error) {
        const data = error?.response?.data || {};
        Object.entries(data.errors || {}).forEach(([key, messages]) => {
            const field = key.startsWith('device_') ? 'location' : key;
            form.setError(field, Array.isArray(messages) ? messages[0] : messages);
        });
    } finally {
        if (!navigating) {
            form.processing = false;
            form.reset('password');
        }
    }
};
</script>

<template>
    <GuestLayout>
        <Head :title="t('auth.login.headTitle')" />

        <section class="space-y-5 sm:space-y-6">
            <div class="space-y-1.5">
                <div class="inline-flex items-center gap-2 rounded-full border border-cyan-400/25 bg-cyan-500/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.2em] text-cyan-300">
                    <span class="h-1.5 w-1.5 rounded-full bg-cyan-400"></span>
                    {{ t('auth.login.portal') }}
                </div>
                <h2 class="text-xl font-bold tracking-tight text-white sm:text-2xl">
                    {{ t('auth.login.title') }}
                </h2>
                <p class="text-xs leading-5 text-slate-300 sm:text-sm sm:leading-6">
                    {{ t('auth.login.subtitle') }}
                </p>
            </div>

            <div
                v-if="status"
                class="rounded-xl border border-emerald-400/30 bg-emerald-500/15 px-4 py-3 text-xs text-emerald-100 sm:text-sm"
            >
                {{ status }}
            </div>

            <form class="space-y-4 sm:space-y-5" @submit.prevent="submit">
                <div>
                    <label for="jm-email" class="block text-xs font-medium text-slate-200">
                        {{ t('auth.login.email') }}
                    </label>
                    <div class="relative mt-1.5">
                        <i class="bi bi-envelope pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i>
                        <input
                            id="jm-email"
                            v-model="form.email"
                            type="email"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="root@host.local"
                            class="block w-full rounded-xl border border-white/15 bg-slate-900/90 py-2.5 pl-10 pr-3.5 text-sm text-slate-100 placeholder:text-slate-500 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-400/30"
                        />
                    </div>
                    <p v-if="form.errors.email" class="mt-1.5 text-xs text-rose-400">{{ form.errors.email }}</p>
                </div>

                <div>
                    <label for="jm-password" class="block text-xs font-medium text-slate-200">
                        {{ t('auth.login.password') }}
                    </label>
                    <div class="relative mt-1.5">
                        <i class="bi bi-shield-lock pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i>
                        <input
                            id="jm-password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            autocomplete="current-password"
                            :placeholder="t('auth.login.passwordPlaceholder')"
                            class="block w-full rounded-xl border border-white/15 bg-slate-900/90 py-2.5 pl-10 pr-10 text-sm text-slate-100 placeholder:text-slate-500 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-400/30"
                        />
                        <button
                            type="button"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg p-1 text-slate-400 hover:text-cyan-300"
                            :aria-label="showPassword ? 'Hide password' : 'Show password'"
                            @click="showPassword = !showPassword"
                        >
                            <i :class="['bi text-sm', showPassword ? 'bi-eye-slash' : 'bi-eye']"></i>
                        </button>
                    </div>
                    <p v-if="form.errors.password" class="mt-1.5 text-xs text-rose-400">{{ form.errors.password }}</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-xs text-slate-300 sm:text-sm">
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            name="remember"
                            class="h-4 w-4 rounded border-white/20 bg-slate-900 text-cyan-400 focus:ring-cyan-400/40"
                        />
                        <span>{{ t('auth.login.remember') }}</span>
                    </label>

                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-xs font-medium text-cyan-300 transition hover:text-cyan-200 sm:text-sm"
                    >
                        {{ t('auth.login.forgot') }}
                    </Link>
                </div>

                <div v-if="askLocation" class="space-y-1.5">
                    <p class="flex items-start gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-[11px] leading-4 text-slate-300">
                        <i class="bi bi-geo-alt mt-0.5 shrink-0 text-cyan-300"></i>
                        <span>
                            {{ t('auth.login.location') }}
                            <template v-if="locationRequired"> {{ t('auth.login.locationRequired') }}</template>
                        </span>
                    </p>
                    <p v-if="form.errors.location" class="text-xs text-rose-400">{{ form.errors.location }}</p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-indigo-500 via-cyan-500 to-emerald-400 px-4 py-3 text-sm font-semibold text-slate-950 shadow-lg shadow-cyan-500/20 transition hover:brightness-110 focus:outline-none focus:ring-2 focus:ring-cyan-400 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <i v-if="form.processing" class="bi bi-arrow-repeat animate-spin"></i>
                    <i v-else class="bi bi-box-arrow-in-right"></i>
                    <span>
                        {{ locating ? t('auth.login.locating') : (form.processing ? t('auth.login.authenticating') : t('auth.login.submit')) }}
                    </span>
                </button>
            </form>
        </section>
    </GuestLayout>
</template>
