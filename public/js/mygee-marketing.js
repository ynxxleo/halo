(() => {
  const nav = document.querySelector('[data-marketing-nav]');
  const menu = document.querySelector('[data-marketing-menu]');
  if (nav && menu) {
    nav.dataset.menuReady = '';
    const closeMenu = () => {
      nav.classList.remove('is-open');
      menu.setAttribute('aria-expanded', 'false');
      menu.textContent = 'Menu';
    };
    menu.addEventListener('click', () => {
      const open = nav.classList.toggle('is-open');
      menu.setAttribute('aria-expanded', String(open));
      menu.textContent = open ? 'Close' : 'Menu';
    });
    nav.querySelectorAll('nav a').forEach(link => link.addEventListener('click', closeMenu));
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && nav.classList.contains('is-open')) {
        closeMenu();
        menu.focus();
      }
    });
  }

  // Static, fictional examples only. These controls make no API/provider calls.
  const scenarios = {
    products: {
      explanation: 'Answers start with your catalogue, rather than guesswork.',
      messages: [
        ['Customer', 'Hi! Do you have the Everyday Tote in sage?'],
        ['MyGee', 'Yes—the Everyday Tote comes in sage and is ₦12,000. Would you like to explore delivery options?'],
        ['Customer', 'That’s the one. Tell me more.']
      ]
    },
    checkout: {
      explanation: 'An order needs the customer’s confirmation. Payment status is checked with Paystack.',
      messages: [
        ['Customer', 'I’d like one Everyday Tote, please.'],
        ['MyGee', 'Let’s review your item and delivery details first. Your confirmation is needed before the order is created.'],
        ['Customer', 'And how do I pay?'],
        ['MyGee', 'After you confirm, I can share a Paystack payment link. Your order updates when payment is verified.']
      ]
    },
    handoff: {
      explanation: 'A human can take over the conversation, with automated replies paused while they help.',
      messages: [
        ['Customer', 'I have a special request. Could I speak with the owner?'],
        ['MyGee', 'Of course. I’ll flag this conversation so the business can help you personally.'],
        ['Business owner', 'Hi! I’m here. Tell me what you have in mind.']
      ]
    }
  };
  const messages = document.querySelector('[data-chat-messages]');
  const explanation = document.querySelector('[data-chat-explainer]');
  const controls = [...document.querySelectorAll('[data-chat-scenario]')];
  controls.forEach(button => button.addEventListener('click', () => {
    const scenario = scenarios[button.dataset.chatScenario];
    if (!messages || !scenario) return;
    const fragment = document.createDocumentFragment();
    scenario.messages.forEach(([speaker, text]) => {
      const item = document.createElement('div');
      item.className = `mg-chat-message ${speaker === 'Customer' ? 'mg-chat-customer' : 'mg-chat-assistant'}`;
      const label = document.createElement('small');
      label.textContent = speaker;
      const content = document.createElement('p');
      content.textContent = text;
      item.append(label, content);
      fragment.append(item);
    });
    messages.replaceChildren(fragment);
    if (explanation) explanation.textContent = scenario.explanation;
    controls.forEach(control => control.setAttribute('aria-pressed', String(control === button)));
  }));

  document.querySelectorAll('[data-confirm-plan]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirmPlan)) event.preventDefault();
  }));
})();
