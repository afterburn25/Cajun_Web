'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'site', 'assets', 'js', 'admin.js'), 'utf8');

class EventTarget {
  constructor() { this.listeners = new Map(); }
  addEventListener(type, listener) {
    const listeners = this.listeners.get(type) || [];
    listeners.push(listener);
    this.listeners.set(type, listeners);
  }
  dispatch(type, event = {}) {
    event.type = type;
    event.target = event.target || this;
    event.preventDefault = event.preventDefault || (() => { event.defaultPrevented = true; });
    for (const listener of this.listeners.get(type) || []) listener(event);
    return event;
  }
}

class Link extends EventTarget {
  constructor(label) {
    super();
    this.dataset = {navLabel: label};
    this.hidden = false;
  }
  matches(selector) { return selector === 'a[data-nav-item]'; }
}

class Group extends EventTarget {
  constructor(name, label, links, active = false, open = false) {
    super();
    this.dataset = {navGroup: name, navLabel: label};
    this.links = links;
    this.active = active;
    this.hidden = false;
    this._open = open;
  }
  get open() { return this._open; }
  set open(value) {
    value = Boolean(value);
    if (value === this._open) return;
    this._open = value;
    queueMicrotask(() => this.dispatch('toggle'));
  }
  hasAttribute(name) {
    if (name === 'data-active') return this.active;
    if (name === 'open') return this.open;
    return false;
  }
  querySelectorAll(selector) {
    assert.equal(selector, 'a[data-nav-item]');
    return this.links;
  }
  matches() { return false; }
  toggle() { this.open = !this.open; }
}

class Search extends EventTarget {
  constructor(container) {
    super();
    this.value = '';
    this.container = container;
  }
  closest(selector) {
    assert.equal(selector, '.admin-nav-search');
    return this.container;
  }
}

function storageFixture(fail = false) {
  const values = new Map();
  return {
    getItem(key) {
      if (fail) throw new Error('storage unavailable');
      return values.has(key) ? values.get(key) : null;
    },
    setItem(key, value) {
      if (fail) throw new Error('storage unavailable');
      values.set(key, String(value));
    },
  };
}

function load(storage, {deepLink = false} = {}) {
  const overview = new Link('overview');
  const clientLink = new Link('clients');
  const licenseLink = new Link('licenses & software');
  const groups = [
    new Group('clients', 'clients & projects', [clientLink]),
    new Group('catalog', 'catalog & licensing', [licenseLink], true, true),
  ];
  const container = {hidden: true, removeAttribute(name) { if (name === 'hidden') this.hidden = false; }};
  const search = new Search(container);
  const status = {textContent: ''};
  const empty = {hidden: true};
  const navigation = {
    dataset: {navAccount: '7'},
    children: [overview, ...groups],
    querySelectorAll(selector) {
      assert.equal(selector, '[data-nav-group]');
      return groups;
    },
  };
  const body = {};
  const documentElement = {};
  const deepLinkTarget = {
    focusCount: 0,
    matches(selector) { return selector === '[data-admin-deep-link-target]'; },
    focus() { this.focusCount++; document.activeElement = this; },
  };
  const document = {
    activeElement: body,
    body,
    documentElement,
    querySelector(selector) {
      return {
        '.admin-sidebar': null,
        '.sidebar-toggle': null,
        '[data-admin-navigation]': navigation,
        '[data-admin-nav-search]': search,
        '[data-admin-nav-search-status]': status,
        '[data-admin-nav-empty]': empty,
        '#software-existing-package-tools': deepLink ? deepLinkTarget : null,
      }[selector] ?? null;
    },
    querySelectorAll(selector) {
      assert.ok(
        selector === '[data-software-editions]' || selector === 'form[data-software-package-upload]',
        `Unexpected selector: ${selector}`,
      );
      return [];
    },
  };
  const window = new EventTarget();
  const animationFrames = [];
  vm.runInNewContext(script, {
    document,
    localStorage: storage,
    location: {
      pathname: '/admin/index.php',
      hash: deepLink ? '#software-existing-package-tools' : '',
    },
    requestAnimationFrame: callback => animationFrames.push(callback),
    window,
  });
  const flushAnimationFrame = () => {
    const callbacks = animationFrames.splice(0);
    for (const callback of callbacks) callback();
  };
  return {groups, search, status, document, window, deepLinkTarget, flushAnimationFrame};
}

const flushToggles = () => new Promise(resolve => setImmediate(resolve));
const keydown = (search, key) => search.dispatch('keydown', {key});

(async () => {
  const storage = storageFixture();
  let page = load(storage);
  await flushToggles();
  const clients = page.groups[0];

  clients.toggle();
  assert.equal(clients.open, true, 'native disclosure changes before its queued toggle event');
  page.search.value = 'license';
  page.search.dispatch('input', {inputType: 'insertText'});
  await flushToggles();
  keydown(page.search, 'Escape');
  await flushToggles();
  assert.equal(clients.open, true, 'Escape restores the state synchronously captured on search entry');

  page = load(storage);
  await flushToggles();
  assert.equal(page.groups[0].open, true, 'captured disclosure state survives a reload');

  page.groups[0].toggle();
  page.search.value = 'client';
  page.search.dispatch('input', {inputType: 'insertFromPaste', data: 'client'});
  assert.equal(page.groups[0].open, true, 'search may open a matching closed group');
  page.search.value = 'license';
  page.search.dispatch('input', {inputType: 'insertText'});
  page.search.value = '';
  page.search.dispatch('input', {inputType: 'deleteContentBackward'});
  await flushToggles();
  assert.equal(page.groups[0].open, false, 'paste, repeated search edits, and the clear input restore only the pre-search snapshot');

  page = load(storage);
  await flushToggles();
  assert.equal(page.groups[0].open, false, 'search-induced opens are not persisted across reload');
  assert.equal(page.groups[1].open, true, 'the active group remains open');

  const unavailable = load(storageFixture(true));
  unavailable.groups[0].toggle();
  unavailable.search.value = 'license';
  unavailable.search.dispatch('input');
  keydown(unavailable.search, 'Escape');
  await flushToggles();
  assert.equal(unavailable.groups[0].open, true, 'in-memory restoration remains available when localStorage fails');

  const deepLink = load(storage, {deepLink: true});
  deepLink.flushAnimationFrame();
  assert.equal(deepLink.document.activeElement, deepLink.deepLinkTarget, 'initial frame focuses the exact administration deep link');
  deepLink.window.dispatch('pageshow');
  deepLink.document.activeElement = deepLink.document.body;
  deepLink.flushAnimationFrame();
  assert.equal(deepLink.document.activeElement, deepLink.deepLinkTarget, 'post-pageshow frame restores focus after browser fragment handling returns it to the document');

  const retainedFocus = load(storage, {deepLink: true});
  retainedFocus.flushAnimationFrame();
  retainedFocus.window.dispatch('pageshow');
  const errorSummary = {};
  retainedFocus.document.activeElement = errorSummary;
  retainedFocus.flushAnimationFrame();
  assert.equal(retainedFocus.document.activeElement, errorSummary, 'post-pageshow frame never steals meaningful corrective focus');

  process.stdout.write(JSON.stringify({passed: true, checks: 10}) + '\n');
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
