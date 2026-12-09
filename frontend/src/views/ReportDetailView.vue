<script>
import ReportActionButton from '@/components/ui/ReportActionButton.vue'
import CandlestickChart from '@/components/analytics/CandlestickChart.vue'
import IconDoc from '@/components/icons/IconDoc.vue'
import IconChat from '@/components/icons/IconChat.vue'
import IconChartBadge from '@/components/icons/IconChartBadge.vue'
import IconGear from '@/components/icons/IconGear.vue'
import { fetchReport, joinReportChat } from '@/api/resources'
import { fileUrl } from '@/api/client'
import { session } from '@/api/session'
import { openLink } from '@/telegram/webapp'

export default {
  name: 'ReportDetailView',
  components: {
    ReportActionButton,
    CandlestickChart,
    IconDoc,
    IconChat,
    IconChartBadge,
    IconGear,
  },
  data() {
    return {
      joining: false,
      joinError: '',
      graphOpen: false,
      reportOpen: false,
      report: {
        title: 'Нефть в 2026 году, как она?',
        date: '12.02.26',
        badge: 'Актуальный',
        description:
          'Здесь мы расскажем о состоянии нефти на момент 2026 года и возможное ее будущее',
      },
    }
  },
  computed: {
    isAdmin() {
      return Boolean(session.user && session.user.is_admin)
    },
    heroStyle() {
      return this.report.coverUrl ? { backgroundImage: `url("${this.report.coverUrl}")` } : null
    },
  },
  mounted() {
    this.load()
  },
  methods: {
    async load() {
      const id = this.$route.params.id
      if (!id) return
      try {
        const data = await fetchReport(id)
        this.report = {
          title: data.title,
          date: data.date,
          badge: data.badge,
          description: data.description,
          body: data.body,
          material: data.material,
          material_icon_url: data.material_icon_url,
          chat: data.chat,
          chartUrl: data.chart_url,
          coverUrl: fileUrl(data.cover_url),
          htmlUrl: fileUrl(data.html_url),
        }
      } catch {
        // оставляем заглушку, если отчёт не загрузился
      }
    },
    toggleReport() {
      this.reportOpen = !this.reportOpen
    },
    toggleGraph() {
      // Если админ указал ссылку на график — открываем её, иначе показываем встроенный.
      if (this.report.chartUrl) {
        openLink(this.report.chartUrl)
        return
      }
      this.graphOpen = !this.graphOpen
    },
    async discuss() {
      if (!this.report.chat) return this.$router.push({ name: 'community' })
      if (this.joining) return
      this.joining = true
      this.joinError = ''
      const path = this.$route.fullPath
      try {
        await joinReportChat(this.$route.params.id)
        if (this.$route.fullPath === path) this.$router.push({ name: 'chat', params: { id: this.report.chat } })
      } catch {
        this.joinError = 'Не удалось открыть чат. Попробуйте ещё раз.'
      } finally {
        this.joining = false
      }
    },
    edit() {
      this.$router.push({ name: 'report-edit', params: { id: this.$route.params.id } })
    },
  },
}
</script>

<template>
  <section class="report">
    <div class="report__hero">
      <!-- Обложка отчёта размыта под шапкой, как в макете -->
      <div v-if="heroStyle" class="report__hero-cover" :style="heroStyle"></div>
      <div class="report__hero-overlay"></div>
      <span v-if="report.badge" class="report__badge">{{ report.badge }}</span>
      <button
        v-if="isAdmin && $route.params.id"
        type="button"
        class="report__gear"
        aria-label="Редактировать отчёт"
        @click="edit"
      >
        <IconGear />
      </button>

      <div class="report__hero-body">
        <div class="report__hero-head">
          <div class="report__titles">
            <h1 class="report__title">{{ report.title }}</h1>
            <p class="report__date">{{ report.date }}</p>
          </div>
          <span class="report__icon"><img v-if="report.material_icon_url" :src="report.material_icon_url" width="20" height="20" alt=""></span>
        </div>
        <p class="report__desc">{{ report.description }}</p>
      </div>
    </div>

    <div class="report__actions">
      <ReportActionButton label="Открыть отчёт" variant="accent" badge="green" @click="toggleReport">
        <template #icon><IconDoc /></template>
      </ReportActionButton>

      <ReportActionButton :label="joining ? 'Открываем чат…' : 'Обсудить'" :disabled="joining" variant="purple" badge="pink" @click="discuss">
        <template #icon><IconChat /></template>
      </ReportActionButton>

      <p v-if="joinError" role="alert">{{ joinError }}</p>
      <ReportActionButton
        :label="graphOpen ? 'Закрыть график' : 'Открыть график'"
        variant="dark"
        badge="green"
        @click="toggleGraph"
      >
        <template #icon><IconChartBadge /></template>
      </ReportActionButton>
    </div>

    <iframe
      v-if="reportOpen && report.htmlUrl"
      class="report__html"
      :src="report.htmlUrl"
      sandbox="allow-scripts"
      title="Отчёт"
    ></iframe>
    <article v-else-if="reportOpen && report.body" class="report__article">
      <p>{{ report.body }}</p>
    </article>
    <article v-else-if="reportOpen" class="report__article">
      <p>
        Нефть остаётся одним из ключевых индикаторов мировой экономики. В 2026 году
        на цену влияют баланс спроса и предложения, политика ОПЕК+ и курс доллара.
      </p>
      <p>
        В этом отчёте мы разбираем основные сценарии, факторы риска и возможные
        уровни цены на горизонте ближайших месяцев.
      </p>
    </article>

    <CandlestickChart v-if="graphOpen" class="report__chart" />
  </section>
</template>

<style scoped>
.report {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-height: var(--app-height);
  padding: 0 var(--space-screen-x) calc(env(safe-area-inset-bottom, 0px) + 32px);
  background: var(--color-bg);
}

.report__hero {
  position: relative;
  margin: 0 calc(-1 * var(--space-screen-x));
  min-height: 420px;
  padding: calc(env(safe-area-inset-top, 0px) + 24px) var(--space-screen-x) 24px;
  border-radius: 0 0 var(--radius-card) var(--radius-card);
  background:
    linear-gradient(115deg, #c9c6d6 0%, #a9adbd 20%, #cfc3cf 38%, #b7c2bf 55%, #c7bcc9 72%, #a7adba 88%, #c4c7d2 100%);
  overflow: hidden;
  display: flex;
  flex-direction: column;
}

.report__hero-cover {
  position: absolute;
  inset: -40px;
  background-size: cover;
  background-position: center;
  filter: blur(24px);
}

.report__gear {
  position: absolute;
  top: calc(env(safe-area-inset-top, 0px) + 24px);
  right: var(--space-screen-x);
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 42px;
  height: 42px;
  border-radius: 50%;
  background: rgba(40, 40, 44, 0.7);
  backdrop-filter: blur(6px);
  color: #fff;
}
.report__gear svg {
  width: 24px;
  height: 24px;
}

.report__html {
  width: 100%;
  min-height: 70vh;
  border: none;
  border-radius: var(--radius-card);
  background: #fff;
}

.report__hero-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(26, 27, 29, 0.35) 0%, rgba(26, 27, 29, 0.1) 35%, rgba(26, 27, 29, 0.85) 100%);
}

.report__back {
  position: relative;
  z-index: 1;
}

.report__badge {
  position: absolute;
  top: calc(env(safe-area-inset-top, 0px) + 28px);
  left: 50%;
  transform: translateX(-50%);
  z-index: 1;
  padding: 8px 16px;
  border-radius: var(--radius-card);
  background: rgba(40, 40, 44, 0.7);
  backdrop-filter: blur(6px);
  font-size: var(--font-size-sm);
}

.report__hero-body {
  position: relative;
  z-index: 1;
  margin-top: auto;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.report__hero-head {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}

.report__titles {
  flex: 1;
  min-width: 0;
}

.report__title {
  font-size: 20px;
  font-weight: 700;
}

.report__date {
  margin-top: 4px;
  font-size: var(--font-size-base);
  color: var(--color-text-secondary);
}

.report__icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: rgba(40, 40, 44, 0.7);
  color: #fff;
  flex-shrink: 0;
}
.report__icon :deep(svg) {
  width: 18px;
  height: 18px;
}

.report__desc {
  font-size: var(--font-size-base);
  line-height: 1.4;
  max-width: 300px;
}

.report__actions {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.report__article {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 16px;
  border-radius: var(--radius-card);
  background: var(--color-surface);
  font-size: var(--font-size-base);
  line-height: 1.45;
  color: var(--color-text);
}
</style>
