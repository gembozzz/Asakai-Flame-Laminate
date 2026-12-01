import Alpine from 'alpinejs';
import { joinWipHistory } from './join-wip-history';

window.Alpine = Alpine;

Alpine.data('joinWipHistory', joinWipHistory);

Alpine.start();
