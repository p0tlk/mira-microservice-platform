import { AbstractControl, ValidationErrors } from '@angular/forms';

export const WEBSITE_URL_MAX_LENGTH = 32;

export function normalizeWebsiteUrl(value: string): string {
  const trimmed = value.trim();

  return /^https?:\/\//i.test(trimmed) ? trimmed : `https://${trimmed}`;
}

export function websiteUrlValidator(control: AbstractControl<string>): ValidationErrors | null {
  const value = control.value.trim();

  if (!value) {
    return null;
  }

  const normalizedUrl = normalizeWebsiteUrl(value);

  if (normalizedUrl.length > WEBSITE_URL_MAX_LENGTH) {
    return {
      maxlength: {
        requiredLength: WEBSITE_URL_MAX_LENGTH,
        actualLength: normalizedUrl.length,
      },
    };
  }

  try {
    const url = new URL(normalizedUrl);
    const hasAllowedProtocol = url.protocol === 'http:' || url.protocol === 'https:';
    const hasWebsiteHost = url.hostname === 'localhost' || url.hostname.includes('.');

    return hasAllowedProtocol && hasWebsiteHost ? null : { websiteUrl: true };
  } catch {
    return { websiteUrl: true };
  }
}
