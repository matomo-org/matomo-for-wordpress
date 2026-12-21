/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 *
 */

import { $, browser, expect } from '@wdio/globals';
import * as fs from 'fs';
import * as path from 'path';
import * as url from 'url';
import MwpPage from './page.js';
import MwpSummaryPage from './summary.page.js';
import Website from '../../website.js';

const dirname = path.dirname(url.fileURLToPath(import.meta.url));

const DOWNLOADS_DIR = path.join(dirname, '..', '..', 'downloads');

async function waitForPluginCardsOrMarketplace() {
  await Website.retry(3, async () => {
    try {
      await browser.waitUntil(async () => {
        return browser.execute(
          () => window.jQuery('.matomo-plugin-card:visible').length > 0
            || window.jQuery('.matomo-marketplace-wizard:visible').length > 0
        );
      }, { timeout: 120000 });
    } catch (e) {
      await browser.refresh();
      await $('#matomo-marketplace-for-wordpress').waitForExist({ timeout: 30000 });
      throw e;
    }
  });
}

class MwpMarketplaceSetupWizard {
  async downloadPlugin(): Promise<string> {
    const downloadUrl = await browser.execute(() => window.jQuery('.download-plugin').attr('href'));
    if (!downloadUrl) {
      throw new Error('could not extract marketplace download URL from page');
    }

    const downloadPath = path.join(DOWNLOADS_DIR, path.basename(downloadUrl));

    await $('.download-plugin').click();
    await browser.waitUntil(() => fs.existsSync(downloadPath), { timeout: 30000 });

    return downloadPath;
  }

  async goToPluginsAdmin(): Promise<void> {
    await $('.open-plugin-upload').click();

    await browser.waitUntil(async () => {
      await browser.pause(2000);
      try {
        await browser.switchWindow(/\/wp-admin\/plugin-install\.php\?tab=upload&mtm_marketplace_install=1/);
        return true;
      } catch (e) {
        return false;
      }
    }, { timeout: 15000 });

    await $('#pluginzip').waitForDisplayed();
  }

  async uploadPluginAndActivate(pathToPlugin: string): Promise<void> {
    await $('#pluginzip').setValue(pathToPlugin);
    await browser.pause(500);
    await $('#install-plugin-submit').click();
    await $('.button=Activate Plugin').waitForDisplayed({ timeout: 30000 });

    await $('.button=Activate Plugin').click();
    await browser.waitUntil(() => {
      return browser.execute(() => /page=matomo-marketplace/.test(window.location.href));
    }, {timeout: 30000});

    await browser.switchWindow(/page=matomo-marketplace/);
  }

  async waitForReload(): Promise<void> {
    await waitForPluginCardsOrMarketplace();
  }
}

class MwpMarketplacePage extends MwpPage {
  readonly setupWizard = new MwpMarketplaceSetupWizard();

  async open() {
    return await super.open('/wp-admin/admin.php?page=matomo-marketplace');
  }

  async prepareWpAdminForScreenshot() {
    await super.prepareWpAdminForScreenshot();

    // Only the pre-install tabs use an em-based margin that changes with suggestion markup.
    await this.addStylesToPage(`
      .wrap > h2.nav-tab-wrapper:has(a[href="?page=matomo-marketplace&tab=marketplace"]) {
        margin-bottom: 16.9px !important;
      }
    `);

    await this.waitForImages();
  }

  async openMarketplacePluginsTab() {
    await $('a.nav-tab=Marketplace').click();

    await this.waitForMarketplaceTab();
  }

  async waitForMarketplaceTab() {
    await waitForPluginCardsOrMarketplace();

    if (await $('.matomo-plugin-card').isExisting()) {
      // change sort to alphabetical
      await this.sortPluginsAlphabetically();

      // remove most plugins so the screenshot will stay the same over time
      await this.removeThirdPartyPlugins();

      await this.waitForImages();
    }
  }

  async sortPluginsAlphabetically() {
    await browser.execute(() => {
      const element = document.querySelector('.matomo-plugin-filters > select');

      const setter = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value').set;
      setter.call(element, 'displayName');

      const event = new Event('change', { bubbles: true });
      element.dispatchEvent(event);
    });
    await browser.pause(1000);
    await waitForPluginCardsOrMarketplace();
  }

  async removeThirdPartyPlugins() {
    await this.addStylesToPage(`
      .matomo-plugin-card[data-plugin-slug="Force SSL"] {
        display: none !important;
      }

      .matomo-plugin-card:not([data-developer="matomo-org"]) {
        display: none !important;
      }
    `);
  }

  async openSubscriptionsTab() {
    await $('a.nav-tab=Premium Features').click();
  }

  async setSubscriptionLicense(license: string) {
    if (!license) {
      throw new Error('no license specified in TEST_SHOP_LICENSE environment var, cannot run test');
    }

    // just for screenshots, make sure the license does not display
    await browser.execute(() => {
      window.jQuery('#license-key-input').attr('type', 'password');
    });

    await browser.execute((l) => {
      window.jQuery('#license-key-input').val(l);
    }, license);

    await $('#wpbody-content .activate-license').click();

    await $('#wpbody-content #matomo-licenses').waitForDisplayed({ timeout: 120000 });
  }

  async installPlugin(plugin: string) {
    for (let attempt = 0; attempt < 3; ++attempt) {
      await browser.execute((p) => {
        window.jQuery(`.matomo-plugin-card[data-plugin-slug="${p}"] .cta-container button`)[0].click();
      }, plugin);

      // A download error is a terminal installer page, not a slow activation link.
      await browser.waitUntil(async () => {
        return await $('#wpbody-content p a.button-primary').isDisplayed()
          || await browser.execute(() => document.body.innerText.includes('Download failed.'));
      }, { timeout: 30000 });

      if (await $('#wpbody-content p a.button-primary').isDisplayed()) {
        return;
      }

      const downloadError = await browser.execute(() => {
        return document.body.innerText.match(/Download failed\.[^\n]*/)?.[0] || 'Download failed.';
      });
      const isGatewayError = /Download failed\.\s*(?:Bad Gateway|Gateway Time[- ]?out|502\b|504\b)/i.test(downloadError);
      if (!isGatewayError || attempt === 2) {
        throw new Error(`Could not install ${plugin}: ${downloadError}`);
      }

      console.log(`Retrying ${plugin} after a marketplace gateway error (attempt ${attempt + 2}/3)`);
      await browser.pause(1000 * (attempt + 1));
      await this.open();
      await this.waitForMarketplaceTab();
    }
  }

  async activateInstalledPlugin() {
    await $('#wpbody-content p a.button-primary').click();
    await $('table.plugins').waitForDisplayed({ timeout: 30000 });
  }

  async bulkInstallMatomoPlugins() {
    // The nonce exists before the asynchronous plugin catalog has finished loading.
    await this.waitForMarketplaceTab();
    await $('[data-bulk-plugins-nonce]').waitForExist();

    const matomoPlugins = await browser.execute(() => {
      return [...window.jQuery('.matomo-plugin-card[data-developer="matomo-org"]')]
        .filter(e => e.querySelector('.cta-container button[disabled]') === null)
        .map((e) => ({
          slug: e.getAttribute('data-plugin-slug'),
          name: window.jQuery(e).find('.card-title').text().replace('›', '').trim(),
        }))
        .filter(p => p.slug !== 'ForceSSL');
    });

    expect(matomoPlugins.length).toBeGreaterThan(0);

    const currentPageUrl = await browser.execute(() => window.location.pathname);

    const installedPluginNames = new Set<string>();
    const installDeadline = Date.now() + 300000;
    let pendingPlugins = matomoPlugins;
    for (let attempt = 0; attempt < 3 && pendingPlugins.length && Date.now() < installDeadline; ++attempt) {
      const nonce = await browser.execute(() => {
        return window.jQuery('#matomo-marketplace-for-wordpress').data('bulk-plugins-nonce');
      });

      const body = new URLSearchParams({
        'tgmpa-page': 'matomo-marketplace',
        plugin_status: 'all',
        _wpnonce: nonce,
        _wp_http_referer: currentPageUrl,
        action: 'tgmpa-bulk-install',
        bulk_action: 'Apply',
        action2: 'tgmpa-bulk-install',
      });
      pendingPlugins.forEach((p) => {
        body.append('plugin[]', p.slug);
      });

      const baseUrl = await Website.baseUrl();
      await browser.execute((bu, b) => {
        (window as any).bulkInstallResponse = null;
        (window as any).bulkInstallError = null;
        window.jQuery.ajax(`${bu}/wp-admin/admin.php?page=matomo-marketplace&tab=install`, {
          method: 'POST',
          data: b,
          dataType: 'html',
          success: function (r) {
            (window as any).bulkInstallResponse = r;
          },
          error: function (jqxhr, textStatus, errorThrown) {
            (window as any).bulkInstallError = errorThrown || textStatus;
          }
        });
      }, baseUrl, body.toString());

      await browser.waitUntil(() => {
        return browser.execute(() => window.bulkInstallResponse !== null || !!window.bulkInstallError);
      }, { timeout: Math.max(1, installDeadline - Date.now()) });

      const bulkInstallError = await browser.execute(() => window.bulkInstallError);
      if (bulkInstallError) {
        throw new Error(bulkInstallError);
      }

      const responseBody = await browser.execute(() => window.bulkInstallResponse) as string;

      const installedPlugins = [...responseBody.matchAll(/<p>\s*(.*?) installed successfully/g)]
        .map(g => g[1].replaceAll('&amp;', '&'));
      installedPlugins.forEach(name => installedPluginNames.add(name));
      pendingPlugins = matomoPlugins.filter(p => !installedPluginNames.has(p.name));

      if (pendingPlugins.length && attempt < 2 && Date.now() < installDeadline) {
        // Keep successful installs and retry only the missing downloads. A failed
        // bulk request otherwise leaves the later language fixtures incomplete.
        console.log(`Retrying missing marketplace installs: ${pendingPlugins.map(p => p.slug).join(', ')}`);
        await browser.refresh();
        await this.waitForMarketplaceTab();
      }
    }

    const allPluginsName = matomoPlugins.map(p => p.name);
    allPluginsName.sort();

    expect([...installedPluginNames].sort()).toEqual(allPluginsName);

    await browser.refresh(); // for new nonce values
    await this.waitForMarketplaceTab();

    return matomoPlugins;
  }

  async bulkActivateMatomoPlugins(installedPlugins: { name: string, slug: string }[]) {
    const currentPageUrl = await browser.execute(() => window.location.pathname);

    await $('[data-bulk-plugins-nonce]').waitForExist();

    const nonce = await browser.execute(() => {
      return window.jQuery('#matomo-marketplace-for-wordpress').data('bulk-plugins-nonce');
    });

    const body = new URLSearchParams({
      'tgmpa-page': 'matomo-marketplace',
      plugin_status: 'all',
      _wpnonce: nonce,
      _wp_http_referer: currentPageUrl,
      action: 'tgmpa-bulk-activate',
      bulk_action: 'Apply',
      action2: 'tgmpa-bulk-activate',
    });
    installedPlugins.forEach((p) => {
      body.append('plugin[]', p.slug);
    });

    const baseUrl = await Website.baseUrl();
    const responseBody = await browser.execute((bu, b) => {
      return new Promise((resolve, reject) => {
        window.jQuery.ajax(`${bu}/wp-admin/admin.php?page=matomo-marketplace&tab=install`, {
          method: 'POST',
          data: b,
          dataType: 'html',
          // success receives the HTML; complete receives a jqXHR object.
          success: resolve,
          error: function (jqxhr, textStatus, errorThrown) {
            reject(errorThrown || textStatus);
          }
        });
      });
    }, baseUrl, body.toString()) as string;

    let activatedPlugins = (/<p>\s*The following plugins were activated successfully: (.*?)\.\s*<\/p>/g.exec(responseBody) || ['', ''])[1]
      .replace(/<\/?strong>/g, '')
      .split(/(?:\band\b)|,/g)
      .map(p => p.trim().replaceAll('&amp;', '&'));
    activatedPlugins.sort();

    const allPluginsName = installedPlugins.map(p => p.name);
    allPluginsName.sort();

    expect(activatedPlugins).toEqual(allPluginsName);

    await MwpSummaryPage.open();

    // make sure headless browsers are tracked otherwise following tests will fail
    await fetch(`${await Website.baseUrl()}/wp-admin/admin-ajax.php`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      body: new URLSearchParams({
        action: 'matomo_test_disable_block_headless',
      }),
    });

    await browser.refresh(); // for new nonce values
  }
}

export default new MwpMarketplacePage();
