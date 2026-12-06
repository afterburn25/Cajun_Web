'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.resolve(__dirname, '..');
const componentsSource = fs.readFileSync(path.join(root, 'site/assets/js/admin-components.js'), 'utf8');
const adminSource = fs.readFileSync(path.join(root, 'site/assets/js/admin.js'), 'utf8');

class EventTargetStub {
  constructor() {
    this.listeners = new Map();
  }

  addEventListener(type, listener) {
    if (!this.listeners.has(type)) this.listeners.set(type, []);
    this.listeners.get(type).push(listener);
  }

  dispatchEvent(event) {
    if (!event.target) event.target = this;
    if (typeof event.defaultPrevented !== 'boolean') event.defaultPrevented = false;
    if (typeof event.preventDefault !== 'function') {
      event.preventDefault = () => { event.defaultPrevented = true; };
    }
    for (const listener of this.listeners.get(event.type) || []) listener(event);
    return !event.defaultPrevented;
  }
}

class CustomEventStub {
  constructor(type) {
    this.type = type;
    this.defaultPrevented = false;
  }

  preventDefault() {
    this.defaultPrevented = true;
  }
}

const nextTurn = () => new Promise(resolve => setImmediate(resolve));

async function exerciseUpload({status, responseURL, eventType = 'load'}) {
  const requests = [];
  const form = new EventTargetStub();
  form.dataset = {};
  form.action = '';
  form.checkValidity = () => true;
  const progress = {hidden: true, value: 0};
  const uploadStatus = {textContent: ''};
  form.querySelector = selector => {
    if (selector === '[data-upload-progress]') return progress;
    if (selector === '[data-upload-status]') return uploadStatus;
    return null;
  };

  class XMLHttpRequestStub extends EventTargetStub {
    constructor() {
      super();
      this.upload = new EventTargetStub();
      this.status = 0;
      this.responseURL = '';
      this.responseText = '';
      requests.push(this);
    }

    open(method, url) {
      this.method = method;
      this.url = url;
    }

    send(body) {
      this.body = body;
    }
  }

  const document = new EventTargetStub();
  document.querySelector = () => null;
  document.querySelectorAll = selector => {
    if (selector === 'form[data-admin-unsaved-warning]' || selector === 'form[data-software-package-upload]') return [form];
    if (selector === '.admin-context-help' || selector === '[data-admin-error-summary]' || selector === '[data-software-editions]') return [];
    throw new Error(`Unexpected selector: ${selector}`);
  };

  const window = new EventTargetStub();
  let assigned = null;
  let navigationPrevented = null;
  const location = {
    href: 'https://example.test/admin/index.php?view=catalog',
    origin: 'https://example.test',
    pathname: '/admin/index.php',
    hash: '',
    assign(href) {
      assigned = href;
      const beforeUnload = {type: 'beforeunload', defaultPrevented: false, returnValue: undefined};
      window.dispatchEvent(beforeUnload);
      navigationPrevented = beforeUnload.defaultPrevented;
    },
  };
  window.location = location;
  window.XMLHttpRequest = XMLHttpRequestStub;

  const context = vm.createContext({
    console,
    CustomEvent: CustomEventStub,
    document,
    DOMParser: class { parseFromString() { return {querySelector: () => null}; } },
    FormData: class { constructor(sourceForm) { this.form = sourceForm; } },
    localStorage: {getItem: () => null, setItem: () => {}},
    location,
    matchMedia: () => ({matches: false, addEventListener: () => {}}),
    requestAnimationFrame: callback => callback(),
    setTimeout,
    clearTimeout,
    URL,
    window,
    XMLHttpRequest: XMLHttpRequestStub,
  });

  vm.runInContext(componentsSource, context, {filename: 'admin-components.js'});
  vm.runInContext(adminSource, context, {filename: 'admin.js'});

  form.dispatchEvent({type: 'input'});
  const submit = {type: 'submit', defaultPrevented: false};
  form.dispatchEvent(submit);
  assert.equal(submit.defaultPrevented, true, 'enhanced upload must cancel native submission');
  assert.equal(requests.length, 1, 'enhanced upload must issue one request');

  const request = requests[0];
  request.status = status;
  request.responseURL = responseURL;
  request.dispatchEvent({type: eventType});
  await nextTurn();

  let retainedDirtyState = null;
  if (assigned === null) {
    const beforeUnload = {type: 'beforeunload', defaultPrevented: false, returnValue: undefined};
    window.dispatchEvent(beforeUnload);
    retainedDirtyState = beforeUnload.defaultPrevented;
  }

  return {assigned, navigationPrevented, retainedDirtyState, uploadStatus: uploadStatus.textContent};
}

(async () => {
  const accepted = await exerciseUpload({
    status: 200,
    responseURL: 'https://example.test/admin/index.php?view=catalog&software_wizard_upload=accepted',
  });
  assert.match(accepted.assigned, /software_wizard_upload=accepted/);
  assert.equal(new URL(accepted.assigned).hash, '#software-onboarding');
  assert.equal(accepted.navigationPrevented, false, 'recognized same-origin success must clear dirty state before navigation');

  const acceptedLegacy = await exerciseUpload({
    status: 200,
    responseURL: 'https://example.test/admin/index.php?view=catalog&software_upload=accepted',
  });
  assert.equal(new URL(acceptedLegacy.assigned).hash, '#software-existing-package-tools');
  assert.equal(acceptedLegacy.navigationPrevented, false, 'recognized legacy success must clear dirty state before navigation');

  const boundedLegacy = await exerciseUpload({
    status: 200,
    responseURL: 'https://example.test/admin/index.php?software_upload=accepted#arbitrary-target',
  });
  assert.equal(new URL(boundedLegacy.assigned).hash, '#software-existing-package-tools', 'recognized review navigation replaces arbitrary fragments with its fixed target');

  const failed = await exerciseUpload({
    status: 422,
    responseURL: 'https://example.test/admin/index.php?view=catalog&software_wizard_upload=rejected',
  });
  assert.equal(failed.assigned, null);
  assert.equal(failed.retainedDirtyState, true, 'failed response must preserve dirty-state protection');

  const crossOrigin = await exerciseUpload({
    status: 200,
    responseURL: 'https://untrusted.example/admin/index.php?software_wizard_upload=accepted',
  });
  assert.equal(crossOrigin.assigned, null);
  assert.equal(crossOrigin.retainedDirtyState, true, 'cross-origin response must preserve dirty-state protection');

  const unrecognized = await exerciseUpload({
    status: 200,
    responseURL: 'https://example.test/admin/index.php?view=catalog',
  });
  assert.equal(unrecognized.assigned, null);
  assert.equal(unrecognized.retainedDirtyState, true, 'unrecognized response must preserve dirty-state protection');

  const ambiguous = await exerciseUpload({
    status: 200,
    responseURL: 'https://example.test/admin/index.php?software_upload=one&software_wizard_upload=two',
  });
  assert.equal(ambiguous.assigned, null);
  assert.equal(ambiguous.retainedDirtyState, true, 'ambiguous review identities must preserve dirty-state protection');

  const interrupted = await exerciseUpload({
    status: 0,
    responseURL: '',
    eventType: 'error',
  });
  assert.equal(interrupted.assigned, null);
  assert.equal(interrupted.retainedDirtyState, true, 'network errors must preserve dirty-state protection');

  console.log('Software upload unsaved-state contract: 8 scenarios passed.');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
