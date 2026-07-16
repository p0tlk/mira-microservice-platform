import { Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { finalize } from 'rxjs';

import { problemMessage } from '../api/api-error';
import { MicroApiClient } from '../api/micro-api.client';
import { AuthStore } from '../auth/auth.store';

@Component({
  selector: 'app-admin-page',
  imports: [
    MatButtonModule,
    MatCardModule,
    MatChipsModule,
    MatIconModule,
    MatProgressSpinnerModule,
  ],
  templateUrl: './admin.page.html',
  styleUrl: './admin.page.scss',
})
export class AdminPage {
  private readonly authStore = inject(AuthStore);
  private readonly apiClient = inject(MicroApiClient);

  protected readonly session = this.authStore.session;
  protected readonly roles = this.authStore.roles;
  protected readonly backendStatus = signal<string | null>(null);
  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);

  constructor() {
    this.loadAdminStatus();
  }

  protected loadAdminStatus(): void {
    this.loading.set(true);
    this.error.set(null);

    this.apiClient
      .getAdminStatus()
      .pipe(finalize(() => this.loading.set(false)))
      .subscribe({
        next: (response) => this.backendStatus.set(response.status),
        error: (error: unknown) => {
          this.backendStatus.set(null);
          this.error.set(problemMessage(error));
        },
      });
  }
}
