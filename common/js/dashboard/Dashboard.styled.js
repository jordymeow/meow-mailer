// The few styled pieces the dashboard tabs share beyond ui.js: the settings action row, and the two
// raw views (error log, phpinfo), white like everything else (Jordy: no more blue panels).
import Styled from 'styled-components';
import { MUTED, LINE } from './ui';

// The sections' content sits right on the page (the sections are buttons in the header), in one
// column with the same breathing room the tab panel used to give.
// The current section looks like the Pro headers' (Jordy, 12-12): the glass of the other buttons, a
// little brighter, a gold edge and a gold icon, instead of NekoButton's silver fill.
const StyledDashboardHeader = Styled.div`
  .neko-button.header.active,
  .neko-button.header.active:hover {
    background: rgba(255, 255, 255, 0.22);
    border-color: rgba(255, 222, 140, 0.95);
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.25), 0 0 0 1px rgba(255, 222, 140, 0.25);

    svg { color: #ffd56b; }
  }
`;

const StyledDashboardBody = Styled.div`
  display: flex;
  flex-direction: column;
  gap: 22px;
  padding: 8px 0 24px;
`;

const StyledSettingAction = Styled.div`
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;

  /* Named, not a bare "span": NekoButton puts its label in a span of its own. */
  .action-note {
    font-size: 12px;
    line-height: 1.5;
    color: ${MUTED};
  }
`;

const LOG_TONES = {
  fatal: '#d64545',
  parse: '#d9622b',
  exception: '#d9622b',
  warning: '#d4881a',
  notice: '#3b82c4',
};

const logTone = ( type ) => LOG_TONES[type] || '#7a8496';

const StyledErrorLogs = Styled.div`
  .logs-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 0 0 12px;
  }

  .logs-filters { display: flex; gap: 6px; flex-wrap: wrap; }

  .logs-filters button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font: inherit;
    font-size: 12.5px;
    font-weight: 600;
    text-transform: capitalize;
    padding: 5px 12px;
    border-radius: 999px;
    border: 0;
    background: #f1f3f8;
    color: var(--neko-font-color);
    cursor: pointer;
    transition: background 0.15s;

    &::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--tone, ${MUTED}); }
    &:first-child::before { display: none; }
    b { color: ${MUTED}; font-weight: 600; }
    &:hover { background: #e7eaf2; }
    &.is-on { background: var(--neko-main-color); color: #fff; b { color: rgba(255, 255, 255, 0.8); } }
  }

  .logs-meta { margin-left: auto; font-size: 12px; color: ${MUTED}; }

  .logs-console {
    max-height: 560px;
    overflow: auto;
    display: flex;
    flex-direction: column;
    gap: 8px;
  }

  .log-row {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 12px 14px;
    border-radius: 12px;
    background: #f8f9fc;
    box-shadow: inset 3px 0 0 var(--tone);
  }

  .log-head {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    font-size: 12px;
    color: ${MUTED};
  }

  .log-type {
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    padding: 2px 8px;
    border-radius: 999px;
    color: var(--tone);
    background: color-mix(in srgb, var(--tone) 14%, white);
  }

  .log-owner { font-weight: 600; color: var(--neko-font-color); }
  .log-count { padding: 1px 7px; border-radius: 999px; background: #e9ecf3; font-weight: 700; color: var(--neko-font-color); }

  .log-content {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12px;
    line-height: 1.6;
    color: #39414f;
    overflow-wrap: anywhere;
  }

  .logs-blank {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 32px 20px;
    text-align: center;
    color: ${MUTED};

    svg { color: #1f9d5c; }
    &.is-failed svg { color: #d4881a; }
    strong { font-size: 15px; color: var(--neko-font-color); }
    span { max-width: 520px; font-size: 13px; line-height: 1.5; }
  }
`;

const StyledPhpInfo = Styled.div`
  .php-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 0 12px;

    .php-search { flex: 0 1 320px; }
    .php-count { font-size: 12px; color: ${MUTED}; }
  }

  .php-body {
    max-height: 520px;
    overflow: auto;
    border: 1px solid ${LINE};
    border-radius: 10px;
    padding: 4px 14px 14px;
    font-size: 13px;
    color: var(--neko-font-color);

    h1 { font-size: 16px; margin: 12px 0 6px; }
    h2 { font-size: 13px; margin: 18px 0 6px; color: var(--neko-main-color); }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    th { text-align: left; font-size: 11px; color: ${MUTED}; padding: 6px 8px; }
    td { padding: 6px 8px; border-top: 1px solid ${LINE}; vertical-align: top; overflow-wrap: anywhere; }
    td.e { width: 34%; font-weight: 600; }
    td.v { color: ${MUTED}; }
    hr { display: none; }
  }

  .php-blank {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    padding: 24px 20px;
    text-align: center;
    color: ${MUTED};
    font-size: 13px;

    &.is-empty svg { color: #d4881a; }
    strong { font-size: 15px; color: var(--neko-font-color); }
  }
`;

export { StyledSettingAction, StyledErrorLogs, StyledPhpInfo, StyledDashboardBody, StyledDashboardHeader, logTone };
