// Retain the original revision on the first five saved reading profiles.
// The additional diagrams use recipe-owned controls from a newer snapshot.
import {entries as readings,revision as readingVersion} from './bookshelf/c4f4890232/figures.js';
import {entries as diagrams,revision as diagramVersion} from './bookshelf/aa7d3563c8/figures.js';
export {book} from './bookshelf/c4f4890232/figures.js';

export const entries=[...readings,...diagrams];
export const textbookRevision=entry=>diagrams.includes(entry)?diagramVersion:readingVersion;
