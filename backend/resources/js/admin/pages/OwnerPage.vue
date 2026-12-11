<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../api';
import ErrorText from '../components/ErrorText.vue';
import Modal from '../components/Modal.vue';

const controls = ref(null);
const pending = ref(null);
const busy = ref(false);
const error = ref('');
const features = [
    { key: 'chat_moderation', label: 'Удаление, очистка и архивация чатов', detail: 'Также ограничивает удаление отчётов вместе с чатами.' },
    { key: 'report_statuses', label: 'Создание, изменение и удаление статусов отчётов' },
    { key: 'report_categories', label: 'Создание, изменение и удаление материалов отчётов' },
    { key: 'admin_access', label: 'Назначение и удаление администраторов приложения' },
];

async function load() {
    try {
        controls.value = await api('GET', '/owner');
    } catch (e) {
        error.value = e.message;
    }
}

async function update(path, data) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        controls.value = await api('PUT', '/owner/' + path, data);
        pending.value = null;
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}

function pause() {
    if (controls.value.paused) {
        update('pause', { paused: false });
        return;
    }
    error.value = '';
    pending.value = {
        title: 'Приостановить проект?',
        description: 'Сайт, мобильное приложение и обычная админка станут недоступны. Возобновить работу можно здесь.',
        action: 'Приостановить проект',
        path: 'pause',
        data: { paused: true },
    };
}

function changeAdmin(admin) {
    const path = 'panel-admins/' + admin.id;
    if (!admin.enabled) {
        update(path, { enabled: true });
        return;
    }
    error.value = '';
    pending.value = {
        title: 'Приостановить доступ?',
        description: 'Учётка «' + admin.login + '» потеряет доступ к веб-админке. Все её сеансы будут завершены.',
        action: 'Приостановить доступ',
        path,
        data: { enabled: false },
    };
}

onMounted(load);
</script>

<template>
    <section class="narrow owner">
        <header class="page-head"><h1>Управление проектом</h1></header>
        <ErrorText v-if="!pending" :message="error" />
        <p v-if="!controls && !error" class="muted" role="status">Загрузка настроек…</p>
        <template v-if="controls">
            <section class="card form">
                <div class="owner-row">
                    <div>
                        <h2>Доступность проекта</h2>
                        <p role="status" class="muted">{{ controls.paused ? 'Проект приостановлен' : 'Проект работает' }}</p>
                    </div>
                    <button class="btn" :class="controls.paused ? 'btn-primary' : 'btn-secondary'" :disabled="busy" @click="pause">
                        {{ controls.paused ? 'Возобновить работу' : 'Приостановить проект' }}
                    </button>
                </div>
            </section>

            <section class="card form">
                <div>
                    <h2>Функции администраторов</h2>
                    <p class="muted">У владельца эти права сохраняются.</p>
                </div>
                <label v-for="feature in features" :key="feature.key" class="owner-row">
                    <span>
                        {{ feature.label }}
                        <small v-if="feature.detail" class="muted">{{ feature.detail }}</small>
                    </span>
                    <input type="checkbox" :checked="controls.features[feature.key]" :disabled="busy"
                           @click.prevent="update('features/' + feature.key, { enabled: !controls.features[feature.key] })">
                </label>
                <div><router-link class="btn btn-secondary" :to="{ name: 'admins' }">Администраторы приложения</router-link></div>
            </section>

            <section class="card form">
                <h2>Учётки веб-админки</h2>
                <p v-if="!controls.panel_admins.length" class="muted">Других учёток пока нет.</p>
                <div v-for="admin in controls.panel_admins" :key="admin.id" class="owner-row">
                    <div>
                        <strong>{{ admin.login }}</strong>
                        <small class="muted">{{ admin.enabled ? 'Доступ открыт' : 'Доступ приостановлен' }}</small>
                    </div>
                    <button class="btn btn-secondary" :disabled="busy" @click="changeAdmin(admin)">
                        {{ admin.enabled ? 'Приостановить доступ' : 'Восстановить доступ' }}
                    </button>
                </div>
            </section>
        </template>

        <Modal v-if="pending" :title="pending.title" @close="!busy && (pending = null)">
            <p>{{ pending.description }}</p>
            <ErrorText :message="error" />
            <div class="dialog-actions">
                <button class="btn" :disabled="busy" @click="pending = null">Отмена</button>
                <button class="btn btn-primary" :disabled="busy" @click="update(pending.path, pending.data)">{{ pending.action }}</button>
            </div>
        </Modal>
    </section>
</template>

<style scoped>
.owner > .card { margin-bottom: 16px; }
.owner h2, .owner p { margin: 0; }
.owner .muted { margin-top: 4px; }
.owner small { display: block; }
.owner-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.owner-row > div, .owner-row > span { overflow-wrap: anywhere; }
label.owner-row { flex-wrap: nowrap; border-top: 1px solid var(--color-divider); padding-top: 12px; cursor: pointer; }
.owner-row input { width: 18px; height: 18px; flex-shrink: 0; accent-color: var(--color-accent); }
</style>
