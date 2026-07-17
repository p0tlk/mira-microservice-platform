import { FormControl } from '@angular/forms';

import { normalizeWebsiteUrl, WEBSITE_URL_MAX_LENGTH, websiteUrlValidator } from './url.validator';

describe('websiteUrlValidator', () => {
  it('accepts http and https urls', () => {
    expect(
      websiteUrlValidator(new FormControl('https://example.test', { nonNullable: true })),
    ).toBeNull();
    expect(
      websiteUrlValidator(new FormControl('http://example.test', { nonNullable: true })),
    ).toBeNull();
    expect(websiteUrlValidator(new FormControl('example.test', { nonNullable: true }))).toBeNull();
    expect(
      websiteUrlValidator(new FormControl('example.test/path', { nonNullable: true })),
    ).toBeNull();
  });

  it('rejects invalid and unsupported urls', () => {
    expect(websiteUrlValidator(new FormControl('example', { nonNullable: true }))).toEqual({
      websiteUrl: true,
    });
    expect(websiteUrlValidator(new FormControl('not a url', { nonNullable: true }))).toEqual({
      websiteUrl: true,
    });
    expect(
      websiteUrlValidator(new FormControl('ftp://example.test', { nonNullable: true })),
    ).toEqual({
      websiteUrl: true,
    });
  });

  it('enforces the limit after normalizing bare domains', () => {
    const allowedUrl = `https://${'a'.repeat(19)}.test`;
    const longUrl = `https://${'a'.repeat(20)}.test`;

    expect(allowedUrl.length).toBe(WEBSITE_URL_MAX_LENGTH);
    expect(websiteUrlValidator(new FormControl(allowedUrl, { nonNullable: true }))).toBeNull();
    expect(websiteUrlValidator(new FormControl(longUrl, { nonNullable: true }))).toEqual({
      maxlength: {
        requiredLength: WEBSITE_URL_MAX_LENGTH,
        actualLength: WEBSITE_URL_MAX_LENGTH + 1,
      },
    });
  });

  it('normalizes bare domains to https urls', () => {
    expect(normalizeWebsiteUrl('example.test')).toBe('https://example.test');
    expect(normalizeWebsiteUrl(' https://example.test ')).toBe('https://example.test');
  });
});
