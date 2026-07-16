import { provideHttpClient } from '@angular/common/http';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideNoopAnimations } from '@angular/platform-browser/animations';
import { provideRouter } from '@angular/router';

import { App } from './app';
import { AuthStore } from './auth/auth.store';

describe('App', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [
        provideHttpClient(),
        provideNoopAnimations(),
        provideRouter([]),
        {
          provide: AuthStore,
          useValue: {
            session: signal(null),
            isLoggedIn: signal(false),
            isAdmin: signal(false),
            logout: vi.fn(async () => undefined),
          },
        },
      ],
    }).compileComponents();
  });

  it('creates the shell', () => {
    const fixture = TestBed.createComponent(App);
    expect(fixture.componentInstance).toBeTruthy();
  });
});
