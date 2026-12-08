import Alpine from 'alpinejs';
import appearance from './appearance';
import lightbox from './lightbox';
import loadMore from './load-more';
import './image-dialogs';

window.Alpine = Alpine;

Alpine.data('ogLightbox', lightbox);
Alpine.data('ogLoadMore', loadMore);
Alpine.store('appearance', appearance);

Alpine.start();
