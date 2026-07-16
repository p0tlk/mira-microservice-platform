import { Component, computed, effect, inject, input, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatDividerModule } from '@angular/material/divider';
import { MatIconModule } from '@angular/material/icon';
import { MatListModule } from '@angular/material/list';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { RouterLink } from '@angular/router';

import { Report } from '../api/api-models';
import { AuthStore } from '../auth/auth.store';
import { reportStatusClass, reportStatusLabel } from './report-status';
import { ReportPollingStore } from './report-polling.store';

@Component({
  selector: 'app-report-detail-page',
  imports: [
    MatButtonModule,
    MatCardModule,
    MatChipsModule,
    MatDividerModule,
    MatIconModule,
    MatListModule,
    MatProgressBarModule,
    MatProgressSpinnerModule,
    RouterLink,
  ],
  providers: [ReportPollingStore],
  templateUrl: './report-detail.page.html',
  styleUrl: './report-detail.page.scss',
})
export class ReportDetailPage {
  readonly uuid = input.required<string>();

  protected readonly store = inject(ReportPollingStore);
  private readonly authStore = inject(AuthStore);
  protected readonly isAdmin = this.authStore.isAdmin;
  protected readonly signingOut = signal(false);
  private readonly demoReport: Report = {
    uuid: 'demo',
    status: 'finished',
    created_at: '10-07-2026 19:00',
    dispatched_at: '10-07-2026 19:01',
    progress: 100,
    website: 'https://google.com',
    data: {},
  };

  protected readonly isUnlockedDemo = computed(() => this.uuid() === 'demo-100');
  protected readonly isLockedDemo = computed(() => this.uuid() === 'demo-locked');
  protected readonly isDemoReport = computed(() => this.isUnlockedDemo() || this.isLockedDemo());
  protected readonly currentReport = computed(() =>
    this.isDemoReport() ? { ...this.demoReport, uuid: this.uuid() } : this.store.report(),
  );
  protected readonly currentError = computed(() => (this.isDemoReport() ? null : this.store.error()));
  protected readonly currentLoading = computed(() => !this.isDemoReport() && this.store.loading());
  protected readonly reportEyebrow = computed(() => {
    if (this.isLockedDemo()) {
      return 'Paywall demo report';
    }

    return this.isUnlockedDemo() ? 'Demo SEO report' : 'Live SEO report';
  });
  protected readonly reportTitle = computed(() => {
    if (this.isLockedDemo()) {
      return 'Locked full-report example';
    }

    return this.isUnlockedDemo() ? '100% report example' : 'Scan progress and summary';
  });
  protected readonly reportIntro = computed(() => {
    if (this.isLockedDemo()) {
      return 'A finished fake report with public summary data and the deeper audit locked behind the account paywall.';
    }

    if (this.isUnlockedDemo()) {
      return 'This is fake frontend data so you can see the finished report UI without waiting for the worker or using premium.';
    }

    return 'Progress comes from the report API. When the scan reaches 100%, the public summary appears and the full audit stays locked.';
  });
  protected readonly statusLabel = reportStatusLabel;
  protected readonly statusClass = reportStatusClass;
  protected readonly previewScore = 82;
  protected readonly previewSummary = [
    {
      label: 'Crawlability',
      value: 'Good',
      detail: 'Homepage is reachable and ready for a deeper crawl.',
    },
    {
      label: 'Metadata',
      value: 'Needs review',
      detail: 'Title and description checks are waiting for the full report.',
    },
    {
      label: 'Performance',
      value: 'Average',
      detail: 'Speed signals are estimated until backend metrics are available.',
    },
  ];
  protected readonly previewFacts = [
    { label: 'Pages scanned', value: '12' },
    { label: 'Issues found', value: '7' },
    { label: 'Quick wins', value: '4' },
  ];
  protected readonly lockedSections = [
    'Technical SEO audit',
    'Metadata and headings',
    'Performance opportunities',
    'Internal link checks',
    'Prioritized recommendations',
  ];
  protected readonly paywallPreview = [
    {
      title: 'Critical issues',
      metric: '3',
      rows: ['Missing H1 on 2 pages', 'Canonical mismatch', '4xx internal target'],
    },
    {
      title: 'Metadata checks',
      metric: '18',
      rows: ['Duplicate titles', 'Short descriptions', 'Open Graph missing'],
    },
    {
      title: 'Growth tasks',
      metric: '11',
      rows: ['Schema markup', 'Image alt coverage', 'Content depth gaps'],
    },
  ];
  protected readonly auditScores = [
    {
      label: 'Performance',
      value: 82,
      tone: 'score-good',
      detail: 'Fast enough for a strong first visit, with a few render-blocking tasks left.',
    },
    {
      label: 'SEO',
      value: 93,
      tone: 'score-great',
      detail: 'Indexing basics, metadata, and crawl hints are mostly in place.',
    },
    {
      label: 'Accessibility',
      value: 91,
      tone: 'score-great',
      detail: 'Readable page structure with small improvements left for labels and contrast.',
    },
    {
      label: 'Best practices',
      value: 96,
      tone: 'score-great',
      detail: 'Modern browser checks and secure page behavior look healthy.',
    },
  ];
  protected readonly webVitalMetrics = [
    { label: 'First Contentful Paint', short: 'FCP', value: '0.8 s', status: 'Good' },
    { label: 'Largest Contentful Paint', short: 'LCP', value: '1.4 s', status: 'Good' },
    { label: 'Speed Index', short: 'SI', value: '1.2 s', status: 'Good' },
    { label: 'Total Blocking Time', short: 'TBT', value: '40 ms', status: 'Good' },
    { label: 'Cumulative Layout Shift', short: 'CLS', value: '0.01', status: 'Good' },
    { label: 'Interaction to Next Paint', short: 'INP', value: '84 ms', status: 'Good' },
  ];
  protected readonly opportunities = [
    {
      title: 'Reduce unused JavaScript',
      impact: 'Save about 90 KB',
      detail: 'Split non-critical scripts so the first render has less work to process.',
    },
    {
      title: 'Serve optimized images',
      impact: 'Save about 120 KB',
      detail: 'Use modern formats and set stable image dimensions to protect layout stability.',
    },
    {
      title: 'Tighten search snippets',
      impact: '4 pages',
      detail: 'Rewrite short descriptions so search results explain the page before the click.',
    },
  ];
  protected readonly diagnostics = [
    'Canonical URL resolves to the audited page.',
    'Robots and sitemap signals are available.',
    'Viewport is configured for mobile devices.',
    'Structured data was not detected on the homepage.',
    'Two images are missing descriptive alt text.',
  ];
  protected readonly seoChecks = [
    {
      label: 'Indexability',
      value: 'Pass',
      detail: 'Page is crawlable and does not block search engines.',
    },
    {
      label: 'Metadata',
      value: 'Review',
      detail: 'Title is present; description could be more specific.',
    },
    {
      label: 'Content signals',
      value: 'Good',
      detail: 'Headings are readable and main content appears early.',
    },
  ];
  protected readonly keywordSignals = [
    {
      term: 'online tools',
      score: 'High',
      detail: 'Appears in visible copy and matches broad informational searches.',
    },
    {
      term: 'website performance',
      score: 'Good',
      detail: 'Useful topic cluster for people comparing speed and UX quality.',
    },
    {
      term: 'search preview',
      score: 'Good',
      detail: 'Clear phrase for visitors who want to understand result snippets.',
    },
    {
      term: 'technical seo',
      score: 'Missing',
      detail: 'Worth adding if this page should rank for audit-focused searches.',
    },
  ];
  protected readonly contentSignals = [
    { label: 'Primary intent', value: 'Informational', detail: 'The page answers what the product does before asking users to act.' },
    { label: 'Word coverage', value: '420 words', detail: 'Enough for a landing page, but thin for competitive SEO topics.' },
    { label: 'Readable terms', value: '86%', detail: 'Most important phrases are simple and easy to scan.' },
    { label: 'Content gap', value: '2 topics', detail: 'Add pricing context and examples to catch more search intent.' },
  ];
  protected readonly latencyTimeline = [
    { label: 'DNS', value: 18, metric: '24 ms' },
    { label: 'Connect', value: 34, metric: '48 ms' },
    { label: 'TLS', value: 42, metric: '64 ms' },
    { label: 'TTFB', value: 74, metric: '210 ms' },
    { label: 'Render', value: 58, metric: '1.1 s' },
    { label: 'Idle', value: 28, metric: '1.6 s' },
  ];
  protected readonly resourceBudget = [
    { label: 'HTML', value: '18 KB', percent: 18 },
    { label: 'CSS', value: '42 KB', percent: 34 },
    { label: 'JavaScript', value: '168 KB', percent: 76 },
    { label: 'Images', value: '220 KB', percent: 84 },
    { label: 'Fonts', value: '36 KB', percent: 28 },
  ];
  protected readonly crawlBreakdown = [
    { label: 'Indexable pages', value: '10', detail: 'Safe to include in search results.' },
    { label: 'Blocked pages', value: '1', detail: 'Blocked intentionally by robots rules.' },
    { label: 'Redirects', value: '2', detail: 'Resolve correctly but add extra hops.' },
    { label: 'Broken links', value: '0', detail: 'No internal 404 links found in the mock crawl.' },
  ];
  protected readonly issueTrend = [
    { label: 'Critical', value: 1, percent: 22 },
    { label: 'Warnings', value: 6, percent: 64 },
    { label: 'Passed', value: 31, percent: 92 },
  ];

  private readonly loadReport = effect(() => {
    if (this.isDemoReport()) {
      this.store.stopPolling();
      return;
    }

    this.store.load(this.uuid());
  });

  protected refresh(): void {
    if (!this.isDemoReport()) {
      this.store.refresh();
    }
  }

  protected signOut(): void {
    this.signingOut.set(true);
    void this.authStore.logout().finally(() => this.signingOut.set(false));
  }

  protected progressValue(report: Report): number {
    return Math.min(100, Math.max(0, report.progress));
  }

  protected isSummaryReady(report: Report): boolean {
    return report.status !== 'failed' && (this.progressValue(report) >= 100 || report.status === 'finished');
  }
}
