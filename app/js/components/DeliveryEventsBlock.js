import { NekoBlock, NekoSettings, NekoInput, NekoMessage, NekoSpacer } from '@neko-ui';

import { useCoreContext } from '@app/contexts/core';
import { events } from '@app/settings';
import { Field } from './ProviderFields';
import SwitchSetting from './SwitchSetting';
import { __ } from '@app/i18n';

const LABELS = { mailgun: 'Mailgun', brevo: 'Brevo', emailit: 'Emailit' };

// Where each provider keeps its webhooks, and which events to tick. Short on purpose:
// the URL does the work, this only says where to paste it.
const HOW_TO = {
  mailgun: __('In Mailgun → Sending → Webhooks, add this URL for Delivered, Permanent Failure and Spam Complaints. Then paste the HTTP webhook signing key (on the same page) below.', 'meow-mailer'),
  brevo: __('In Brevo → Transactional → Settings → Webhooks, add this URL with Delivered, Hard bounce, Blocked, Invalid email and Spam ticked.', 'meow-mailer'),
  emailit: __('In Emailit → Webhooks, add this URL (all events is fine). Then paste its signing secret (it starts with whsec_) below.', 'meow-mailer'),
};

/**
 * Delivery Events: the provider tells us what happened after it accepted an email,
 * so the log can say Delivered, Bounced or Marked as spam instead of only Sent.
 * Shown only for the supported providers this site actually uses.
 */
const DeliveryEventsBlock = () => {
  const { state, actions } = useCoreContext();
  const { options } = state;
  const used = [options.provider, options.route_provider, options.fallback_provider];
  const providers = Object.keys(LABELS).filter((p) => used.includes(p));
  if (!providers.length || !events.urls) {
    return null;
  }

  return (
    <NekoBlock title={__('Delivery Events', 'meow-mailer')}
      subtitle={__('Learn what happened after your provider accepted an email: delivered, bounced, or marked as spam.', 'meow-mailer')}>
      {providers.map((p) => {
        const creds = (options.providers || {})[p] || {};
        return (
          <div key={p}>
            <NekoSettings title={LABELS[p]}>
              <NekoInput name={`events_url_${p}`} value={events.urls[p]} readOnly
                onFocus={(e) => e.target.select && e.target.select()}
                description={HOW_TO[p]} />
            </NekoSettings>
            {p !== 'brevo' && (
              <Field field={{ name: 'webhook_key', type: 'password', label: __('Signing Key', 'meow-mailer') }}
                value={creds.webhook_key} providerKey={p}
                onChange={(v) => actions.updateProviderOption(v, 'webhook_key', p)} />
            )}
            <NekoSpacer />
          </div>
        );
      })}
      <NekoMessage variant="info">
        {__('Events only update emails that are still in your log. Keep this URL private: it is what lets your provider in.', 'meow-mailer')}
      </NekoMessage>
      {events.fluentcrm && <>
        <NekoSpacer />
        <SwitchSetting title={__('Update FluentCRM', 'meow-mailer')} name="events_fluentcrm" checked={!!options.events_fluentcrm}
          onChange={(v) => actions.updateOption(v, 'events_fluentcrm')}
          description={__('Mark the contacts whose emails bounce or are reported as spam, so your next campaigns skip them. Contacts who unsubscribed stay unsubscribed.', 'meow-mailer')} />
      </>}
    </NekoBlock>
  );
};

export default DeliveryEventsBlock;
