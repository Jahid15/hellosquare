// Office phone add-on entry: starts the floating phone when the page has one (phone::widget).
// startPhone() ignores repeat calls, so running on first load and after wire:navigate is safe.
import { startPhone } from './phone.js';

const go = () => {
    const root = document.querySelector('[data-hs-phone]');
    if (root) startPhone(root);
};
go();
document.addEventListener('livewire:navigated', go);
