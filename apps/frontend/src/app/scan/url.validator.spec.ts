import { FormControl } from '@angular/forms';

import { normalizeWebsiteUrl, websiteUrlValidator } from './url.validator';

describe('websiteUrlValidator', () => {
  it('accepts http and https urls', () => {
    expect(websiteUrlValidator(new FormControl('https://example.test', { nonNullable: true }))).toBeNull();
    expect(websiteUrlValidator(new FormControl('http://example.test', { nonNullable: true }))).toBeNull();
    expect(websiteUrlValidator(new FormControl('example.test', { nonNullable: true }))).toBeNull();
    expect(websiteUrlValidator(new FormControl('example.test/path', { nonNullable: true }))).toBeNull();
  });

  it('rejects invalid and unsupported urls', () => {
    expect(websiteUrlValidator(new FormControl('example', { nonNullable: true }))).toEqual({ websiteUrl: true });
    expect(websiteUrlValidator(new FormControl('not a url', { nonNullable: true }))).toEqual({ websiteUrl: true });
    expect(websiteUrlValidator(new FormControl('ftp://example.test', { nonNullable: true }))).toEqual({
      websiteUrl: true,
    });
  });

  it('normalizes bare domains to https urls', () => {
    expect(normalizeWebsiteUrl('example.test')).toBe('https://example.test');
    expect(normalizeWebsiteUrl(' https://example.test ')).toBe('https://example.test');
  });
});
