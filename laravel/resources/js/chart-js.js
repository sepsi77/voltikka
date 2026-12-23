// Chart.js for the guide charts and the CMS pages. Their inline scripts start the charts on
// DOMContentLoaded, which comes after this module, and read the global Chart.
import Chart from 'chart.js/auto';

window.Chart = Chart;
