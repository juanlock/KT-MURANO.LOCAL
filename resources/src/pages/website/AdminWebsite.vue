<template>
  <div class="page">
    <PageHeader :title="$t('Admin_Website')" :breadcrumb="[$t('Admin_Website')]">
      <template #actions>
        <a-button v-if="info.site_url" :href="info.site_url" target="_blank" rel="noopener"><template #icon><EyeOutlined /></template>{{ tr('View website', 'Ver sitio web') }}</a-button>
      </template>
    </PageHeader>
    <a-card :body-style="{ padding: '8px 12px 12px' }">
      <a-spin v-if="loading" style="display: block; padding: 48px 0" />
      <a-result v-else-if="failed" status="warning" :title="failed" />
      <a-tabs v-else v-model:activeKey="tab" destroy-inactive-tab-pane>
        <template v-if="info.mode === 'imported'">
          <a-tab-pane v-if="info.available" key="content" :tab="tr('Content', 'Contenido')"><SiteContent /></a-tab-pane>
          <a-tab-pane key="pages" :tab="tr('Texts and pictures', 'Textos y fotos')"><SitePagesEditor /></a-tab-pane>
          <a-tab-pane v-if="info.features?.menu || isSuper" key="menu" :tab="tr('Menu', 'Menú')"><StoreMenusPanel embedded owner="website" mode="site" /></a-tab-pane>
          <a-tab-pane v-if="info.features?.structure" key="structure" :tab="tr('Structure', 'Estructura')"><SiteStructure /></a-tab-pane>
          <a-tab-pane v-if="info.features?.form || info.features?.structure" key="form" :tab="tr('Contact form', 'Formulario de contacto')"><SiteForm /></a-tab-pane>
          <a-tab-pane v-if="isSuper" key="look" :tab="tr('Appearance', 'Apariencia')"><SiteLook /></a-tab-pane>
        </template>
        <a-tab-pane v-else-if="info.mode === 'onepage'" key="onepage" :tab="tr('Content', 'Contenido')"><OnePageEditor applied :public-url="info.site_url" /></a-tab-pane>
        <template v-else>
          <a-tab-pane key="pages" :tab="tr('Pages', 'Páginas')"><StorePagesPanel embedded /></a-tab-pane>
          <a-tab-pane key="menu" :tab="tr('Menu', 'Menú')"><StoreMenusPanel embedded owner="website" mode="store" /></a-tab-pane>
        </template>
      </a-tabs>
    </a-card>
  </div>
</template>

<script setup>
/**
 * Admin Website (2027-01-01, user): what a COMPANY manages of its own website -- content, texts, menu, structure, contact
 * form. Choosing, importing or redesigning the website is Website Management, only the SuperAdmin's. Permission website_content.
 */
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { EyeOutlined } from '@ant-design/icons-vue';
import PageHeader from '../../components/PageHeader.vue';
import StorePagesPanel from '../store/Pages.vue';
import StoreMenusPanel from '../store/Menus.vue';
import SitePagesEditor from '../store/SitePagesEditor.vue';
import OnePageEditor from '../store/OnePageEditor.vue';
import SiteContent from './SiteContent.vue';
import SiteStructure from './SiteStructure.vue';
import SiteForm from './SiteForm.vue';
import SiteLook from './SiteLook.vue';
import http from '../../lib/http';
import { useAuthStore } from '../../stores/auth';
import { useTr } from '../../lib/useTr';

const tr = useTr();
const auth = useAuthStore();
const route = useRoute();
const isSuper = computed(() => auth.user?.type === 'SuperAdmin');
const info = ref({});
const loading = ref(true);
const failed = ref('');
const tab = ref(String(route.query.tab || ''));
onMounted(async () => {
  try {
    info.value = await http.get('admin/website/content');
    // A tab this website doesn't have (an old link): the first one.
    const f = info.value.features || {};
    const has = { content: info.value.available, menu: f.menu || isSuper.value, structure: f.structure, form: f.form || f.structure, look: isSuper.value, pages: true };
    if (info.value.mode === 'imported' && !has[tab.value]) tab.value = '';
    if (!tab.value) tab.value = info.value.mode === 'onepage' ? 'onepage' : (info.value.available ? 'content' : 'pages');
  } catch (e) {
    failed.value = e?.response?.data?.message || tr('It could not be loaded', 'No se pudo cargar');
  } finally {
    loading.value = false;
  }
});
</script>
