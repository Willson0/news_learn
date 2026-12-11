<template>
    <section>
        <header class="page-head">
            <div>
                <h1>Отчёты</h1>
                <p class="muted">Видимость отчёта определяется его статусом</p>
            </div>
            <button class="btn btn-primary" :disabled="!instruments.length || !Object.keys(reportStatuses).length" @click="openForm(null)">Новый отчёт</button>
        </header>
        <ErrorText :message="error" />

        <table class="table">
            <thead>
                <tr><th>Отчёт</th><th>Инструмент</th><th>Статус</th><th>Обновлён</th><th /></tr>
            </thead>
            <tbody>
                <tr v-for="r in reports" :key="r.id">
                    <td>
                        <div class="strong">{{ r.title }}</div>
                        <div class="muted small">{{ r.description }}</div>
                    </td>
                    <td>{{ r.instrument || '—' }}</td>
                    <td>
                        <select class="input" :aria-label="'Статус отчёта ' + r.title" :value="r.status"
                                :disabled="busyId !== null || !Object.keys(reportStatuses).length" @change="setStatus(r, $event)">
                            <option v-for="(label, key) in reportStatuses" :key="key" :value="key">{{ label }}</option>
                        </select>
                    </td>
                    <td>{{ r.updated_at }}</td>
                    <td class="actions">
                        <button class="btn btn-secondary" @click="openForm(r)">Изменить</button>
                        <button v-if="canDelete" class="btn btn-ghost" @click="remove(r)">Удалить</button>
                    </td>
                </tr>
                <tr v-if="!loading && reports.length === 0"><td colspan="5" class="muted">Отчётов пока нет</td></tr>
            </tbody>
        </table>

        <ReportDialog v-if="form" :report="form.report" :instruments="instruments" :report-statuses="reportStatuses" @close="form = null" @saved="onSaved" />
    </section>
</template>

<script>
import { api, session } from '../api';
import ErrorText from '../components/ErrorText.vue';
import ReportDialog from '../components/ReportDialog.vue';

export default {
    name: 'ReportsPage',
    components: { ErrorText, ReportDialog },
    computed: {
        canDelete() {
            return session.features.chat_moderation;
        },
    },
    data() {
        return {
            reportStatuses: {},
            reports: [],
            instruments: [],
            loading: false,
            busyId: null,
            form: null,
            error: '',
        };
    },
    mounted() {
        api('GET', '/statuses').then(({ data }) => {
            this.reportStatuses = Object.fromEntries(data.map(s => [s.key, s.label]));
        }).catch(e => { this.error = e.message; });
        this.load();
        api('GET', '/instruments').then((res) => {
            this.instruments = res.data || res;
        }).catch(e => { this.error = e.message; });
    },
    methods: {
        async load() {
            this.loading = true;
            try {
                this.reports = (await api('GET', '/reports')).data;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.loading = false;
            }
        },
        openForm(report) {
            this.form = { report };
        },
        onSaved() {
            this.form = null;
            this.load();
        },
        async setStatus(r, event) {
            const select = event.target;
            const status = select.value;
            select.value = r.status;
            this.error = '';
            this.busyId = r.id;
            try {
                await api('POST', `/reports/${r.id}/status`, { status });
                await this.load();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busyId = null;
            }
        },
        async remove(r) {
            if (!window.confirm(`Удалить отчёт «${r.title}» у всех пользователей вместе с чатом?`)) return;
            try {
                await api('DELETE', `/reports/${r.id}`);
                await this.load();
            } catch (e) {
                this.error = e.message;
            }
        },
    },
};
</script>
