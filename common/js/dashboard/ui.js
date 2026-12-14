// The dashboard's shared look: coloured bento tiles (Home, Health) and white cards for the rest.
import Styled from 'styled-components';

const GREEN = '#1f9d5c';
const ORANGE = '#d4881a';
const RED = '#d64545';
const GREY = '#b8c0cc';
const MUTED = 'var(--neko-gray-60, #7a8496)';
const LINE = '#eef1f6';
const TONE_COLORS = { good: GREEN, warning: ORANGE, bad: RED };

const card = `
  background: white;
  border-radius: 12px;
  box-shadow: 0 0 0 1px #e6e8ef, 0 1px 2px rgba(15, 23, 42, 0.04);
`;

// A white card with a list of rows, the building block of the Home and Site tabs.
const StyledPanel = Styled.div`
  ${card}
  overflow: hidden;

  .panel-title {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 18px 10px;
    font-size: 12px;
    font-weight: 600;
    color: ${MUTED};
    text-transform: uppercase;
    letter-spacing: 0.06em;

    .panel-side { margin-left: auto; text-transform: none; letter-spacing: 0; font-weight: 400; }
    /* A card's one action sits at its top right, not alone at the bottom (Jordy). */
    .panel-action { margin-left: auto; text-transform: none; letter-spacing: 0; }
    .panel-side + .panel-action { margin-left: 4px; }
  }

  .row.is-pending { opacity: 0.45; }

  /* A calm list: no rule between rows, regular weight. */
  &.calm .row { border-top: none; padding: 6px 18px; }
  &.calm .row:last-child { padding-bottom: 14px; }
  &.calm .row-label, &.calm .row-value { font-weight: 400; }

  .row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 18px;
    border-top: 1px solid ${LINE};
    font-size: 14px;
    color: var(--neko-font-color);

    > img { width: 22px; height: 22px; border-radius: 6px; flex: none; }
    /* Every row keeps a 22px icon slot, logo or glyph, so the text always starts at the same place. */
    > svg { width: 22px; flex: none; }
    .row-text { flex: 1; min-width: 0; }
    .row-label { font-weight: 600; }
    .row-note { color: ${MUTED}; font-size: 13px; }
    .row-value { font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
  }

  .tone-icon { flex: none; }
  .tone-icon.good { color: ${GREEN}; }
  .tone-icon.warning { color: ${ORANGE}; }
  .tone-icon.bad { color: ${RED}; }
  .tone-icon.neutral { color: ${GREY}; }

  a.action, button.action {
    font: inherit;
    font-weight: 600;
    color: var(--neko-main-color);
    background: none;
    border: 0;
    padding: 0;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    &:hover, &:focus-visible { text-decoration: underline; }
  }
`;

// The bento tiles of Home and Health (Jordy, 12-12: "very fun"). A tile is coloured by --c1/--c2,
// says one thing big, and carries a picture big and tilted off its bottom right corner: a mascot
// (.mascot) or a white glyph (.deco). Both sit behind the text and never take a click.
const TILE_TONES = {
  good: ['#34b872', '#1c8a57'],
  warning: ['#f2a640', '#d4721a'],
  bad: ['#ee6363', '#c23b3b'],
  none: ['#8b93a7', '#5f677b'],
  ai: ['#7a5cf0', '#3d38a8'],
  night: ['#33568f', '#1b2c55'],
  peach: ['#ff9a7b', '#e0607e'],
};
const tileColors = ( name ) => {
  const [c1, c2] = TILE_TONES[name] || TILE_TONES.none;
  return { '--c1': c1, '--c2': c2 };
};

const tileKit = `
  .tile {
    position: relative;
    isolation: isolate;
    /* clip, not just hidden: the picture sticks out of the corner, and a hidden overflow can still be
       scrolled, so focusing a button inside used to slide the whole tile up. */
    overflow: hidden;
    overflow: clip;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
    padding: 18px 20px;
    border-radius: 22px;
    color: #fff;
    background: linear-gradient(140deg, var(--c1, #8b93a7), var(--c2, #5f677b));
  }
  .tile.white { color: var(--neko-font-color); background: #fff; box-shadow: 0 0 0 1px #e6e8ef; }

  .tile .mascot {
    position: absolute;
    z-index: -1;
    right: -14px;
    bottom: -18px;
    width: 128px;
    height: 128px;
    border-radius: 28px;
    transform: rotate(-8deg);
    filter: drop-shadow(0 10px 16px rgba(0, 0, 0, 0.25));
    pointer-events: none;
  }
  .tile .deco {
    position: absolute;
    z-index: -1;
    right: -18px;
    bottom: -22px;
    width: 120px;
    height: 120px;
    color: #fff;
    opacity: 0.22;
    transform: rotate(-12deg);
    pointer-events: none;
  }

  .tile .name { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 700; }
  .tile .sub { max-width: 62%; font-size: 13px; line-height: 1.35; opacity: 0.92; }
  .tile .num {
    position: relative;
    margin-top: auto;
    font-size: 40px;
    font-weight: 800;
    line-height: 1;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
    small { margin-left: 6px; font-size: 14px; font-weight: 600; letter-spacing: 0; opacity: 0.85; }
  }
  .tile .word { margin-top: auto; font-size: 30px; font-weight: 800; letter-spacing: -0.02em; line-height: 1.05; }

  /* The tile's one action: a translucent pill. Also used as a <button>. */
  .tile .go {
    align-self: flex-start;
    margin-top: auto;
    padding: 6px 12px;
    border: 0;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.2);
    color: #fff;
    font: inherit;
    font-size: 12.5px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.2s;
    &:hover, &:focus-visible { background: rgba(255, 255, 255, 0.32); color: #fff; }
    &:disabled { opacity: 0.7; cursor: default; }
  }
  .tile.white .go { background: #eef3fd; color: var(--neko-main-color); &:hover { background: #e1eafb; } }
  .tile .num + .go, .tile .word + .go { margin-top: 12px; }
`;

export { GREEN, ORANGE, RED, GREY, MUTED, LINE, TONE_COLORS, card, StyledPanel, tileKit, tileColors };
