import './bootstrap';
import registerSalaryRateFilters from './salary-rate-filters';
import './profile-date-picker';
import './pds-editor';
import Chart from 'chart.js/auto';
import Alpine from 'alpinejs';
import registerMoneyInput from './money-input';

window.Chart = Chart;
window.Alpine = Alpine;

registerMoneyInput(Alpine);
registerSalaryRateFilters(Alpine);
Alpine.start();
