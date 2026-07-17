import { signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideNoopAnimations } from '@angular/platform-browser/animations';
import { Router, provideRouter } from '@angular/router';
import { of } from 'rxjs';

import { ApiEnvelope, Report } from '../api/api-models';
import { MicroApiClient } from '../api/micro-api.client';
import { AuthStore } from '../auth/auth.store';
import { ScanPage } from './scan.page';

describe('ScanPage', () => {
  let fixture: ComponentFixture<ScanPage>;
  const reportResponse: ApiEnvelope<Report> = {
    status: 'success',
    message: 'Scan queued.',
    data: {
      uuid: 'report-1',
      status: 'created',
      created_at: null,
      dispatched_at: null,
      progress: 0,
      website: 'https://example.test',
      data: {},
    },
  };
  const apiClient = {
    createReport: vi.fn(() => of(reportResponse)),
  };

  beforeEach(async () => {
    apiClient.createReport.mockClear();

    await TestBed.configureTestingModule({
      imports: [ScanPage],
      providers: [
        provideNoopAnimations(),
        provideRouter([]),
        { provide: MicroApiClient, useValue: apiClient },
        {
          provide: AuthStore,
          useValue: {
            session: signal({
              subject: 'user-1',
              username: 'user',
              displayName: 'Example User',
              email: 'user@example.test',
              roles: ['user'],
            }),
            isAdmin: signal(false),
            logout: vi.fn(async () => undefined),
          },
        },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(ScanPage);
    fixture.detectChanges();
  });

  it('prevents native form navigation and dispatches the scan through the API client', () => {
    const router = TestBed.inject(Router);
    const navigate = vi.spyOn(router, 'navigate').mockResolvedValue(true);
    const page = fixture.nativeElement as HTMLElement;
    const input = page.querySelector<HTMLInputElement>('#website-url');
    const form = page.querySelector<HTMLFormElement>('form[aria-label="Website scan"]');

    expect(input).not.toBeNull();
    expect(form).not.toBeNull();

    if (!input || !form) {
      throw new Error('Expected the website scan form.');
    }

    expect(input.maxLength).toBe(32);

    input.value = 'example.test';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    fixture.detectChanges();

    const submitEvent = new SubmitEvent('submit', { bubbles: true, cancelable: true });
    const dispatchResult = form.dispatchEvent(submitEvent);

    expect(dispatchResult).toBe(false);
    expect(submitEvent.defaultPrevented).toBe(true);
    expect(apiClient.createReport).toHaveBeenCalledOnce();
    expect(apiClient.createReport).toHaveBeenCalledWith('https://example.test', expect.any(String));
    expect(navigate).toHaveBeenCalledWith(['/reports', 'report-1']);
  });
});
