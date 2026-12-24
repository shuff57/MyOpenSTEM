import { createApp } from 'vue';
import App from './App.vue';
import router from './router';
import { fluent, stemWords } from './i18n';

createApp(App)
  .use(router)
  .use(fluent)
  .use(stemWords)
  .mount('#app');
