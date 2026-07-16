import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { Router, RouterLink } from '@angular/router';
import { finalize, startWith } from 'rxjs';

import { problemMessage } from '../api/api-error';
import { MicroApiClient } from '../api/micro-api.client';
import { AuthStore } from '../auth/auth.store';
import { normalizeWebsiteUrl, WEBSITE_URL_MAX_LENGTH, websiteUrlValidator } from './url.validator';

@Component({
  selector: 'app-scan-page',
  imports: [
    MatButtonModule,
    MatIconModule,
    MatProgressSpinnerModule,
    MatSnackBarModule,
    ReactiveFormsModule,
    RouterLink,
  ],
  templateUrl: './scan.page.html',
  styleUrl: './scan.page.scss',
})
export class ScanPage {
  private readonly apiClient = inject(MicroApiClient);
  private readonly router = inject(Router);
  private readonly snackBar = inject(MatSnackBar);
  private readonly authStore = inject(AuthStore);

  protected readonly session = this.authStore.session;
  protected readonly isAdmin = this.authStore.isAdmin;
  protected readonly signingOut = signal(false);
  protected readonly urlMaxLength = WEBSITE_URL_MAX_LENGTH;
  protected readonly urlControl = new FormControl('', {
    nonNullable: true,
    validators: [Validators.required, websiteUrlValidator],
  });
  protected readonly submitting = signal(false);
  protected readonly error = signal<string | null>(null);
  private readonly urlStatus = toSignal(
    this.urlControl.statusChanges.pipe(startWith(this.urlControl.status)),
  );
  protected readonly canSubmit = computed(() => this.urlStatus() === 'VALID' && !this.submitting());

  protected signOut(): void {
    this.signingOut.set(true);
    void this.authStore.logout().finally(() => this.signingOut.set(false));
  }

  protected startScan(event: SubmitEvent): void {
    event.preventDefault();

    if (this.urlControl.invalid) {
      this.urlControl.markAsTouched();
      return;
    }

    const url = normalizeWebsiteUrl(this.urlControl.value);
    const idempotencyKey = crypto.randomUUID();

    this.submitting.set(true);
    this.error.set(null);

    this.apiClient
      .createReport(url, idempotencyKey)
      .pipe(finalize(() => this.submitting.set(false)))
      .subscribe({
        next: (response) => {
          this.snackBar.open('Scan queued.', 'Dismiss', { duration: 3000 });
          void this.router.navigate(['/reports', response.data.uuid]);
        },
        error: (error: unknown) => this.error.set(problemMessage(error)),
      });
  }
}
