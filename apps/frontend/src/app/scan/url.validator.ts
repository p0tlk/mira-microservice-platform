import { AbstractControl, ValidationErrors } from '@angular/forms';

export function normalizeWebsiteUrl(value: string): string {
  const trimmed = value.trim();

  return /^https?:\/\//i.test(trimmed) ? trimmed : `https://${trimmed}`;
}

export function websiteUrlValidator(control: AbstractControl<string>): ValidationErrors | null {
  const value = control.value.trim();

  if (!value) {
    return null;
  }

  try {
    const url = new URL(normalizeWebsiteUrl(value));
    const hasAllowedProtocol = url.protocol === 'http:' || url.protocol === 'https:';
    const hasWebsiteHost = url.hostname === 'localhost' || url.hostname.includes('.');

    return hasAllowedProtocol && hasWebsiteHost ? null : { websiteUrl: true };
  } catch {
    return { websiteUrl: true };
  }
}
