<script setup lang="ts">
import FloatingInput from '@/components/FloatingInput.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Lock, Mail } from 'lucide-vue-next';

interface Props {
    token: string;
    email: string;
}

const props = defineProps<Props>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <AuthLayout title="Reset password" description="Please enter your new password below">
        <Head title="Reset password" />

        <form @submit.prevent="submit">
            <div class="grid gap-5">
                <div class="grid gap-1.5">
                    <FloatingInput
                        id="email"
                        v-model="form.email"
                        label="Email"
                        type="email"
                        autocomplete="email"
                        readonly
                        :icon="Mail"
                        :has-error="Boolean(form.errors.email)"
                    />
                    <InputError :message="form.errors.email" />
                </div>

                <div class="grid gap-1.5">
                    <FloatingInput
                        id="password"
                        v-model="form.password"
                        label="Kata Sandi Baru"
                        type="password"
                        required
                        autofocus
                        autocomplete="new-password"
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password)"
                    />
                    <InputError :message="form.errors.password" />
                </div>

                <div class="grid gap-1.5">
                    <FloatingInput
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        label="Konfirmasi Kata Sandi"
                        type="password"
                        required
                        autocomplete="new-password"
                        :icon="Lock"
                        :has-error="Boolean(form.errors.password_confirmation)"
                    />
                    <InputError :message="form.errors.password_confirmation" />
                </div>

                <Button type="submit" class="mt-4 w-full" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Reset password
                </Button>
            </div>
        </form>
    </AuthLayout>
</template>
