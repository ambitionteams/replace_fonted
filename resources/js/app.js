import { initCurrency } from './currency';
import { initMenu } from './menu';
import { initDomainSearch } from './domain-search';
import { initCookieBar, initUi } from './ui';
import { initUiKit } from './ui-kit';

initCurrency();
initMenu();
initDomainSearch();
initUi();
initCookieBar();
initUiKit();

const horizon = document.querySelector('[data-horizon]');
if (horizon) import('./horizon').then(({ initHorizon }) => initHorizon(horizon));
