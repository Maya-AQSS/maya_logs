import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const state = vi.hoisted(() => ({ permissions: [] as string[] }));

vi.mock('../api/deployments', () => ({
  fetchDeployments: vi.fn(),
  fetchDeploymentEvents: vi.fn(),
}));
vi.mock('../features/user-profile', () => ({
  useUserProfile: () => ({ hasPermission: (slug: string) => state.permissions.includes(slug) }),
}));
vi.mock('../components/layout/PermissionGate', () => ({
  PermissionGate: ({ permission, children }: { permission: string; children: React.ReactNode }) =>
    state.permissions.includes(permission) ? children : <p>sin permiso</p>,
}));

import { fetchDeploymentEvents, fetchDeployments } from '../api/deployments';
import { i18n } from '../i18n';
import { deploymentEnvironment, deploymentService } from '../test/deployments';
import { DeploymentsPage } from './DeploymentsPage';

function renderPage() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <DeploymentsPage />
    </QueryClientProvider>,
  );
}

describe('DeploymentsPage', () => {
  beforeEach(async () => {
    vi.clearAllMocks();
    await i18n.changeLanguage('es');
    state.permissions = ['deployments.index'];
    vi.mocked(fetchDeploymentEvents).mockResolvedValue([]);
  });

  it('no pide nada sin el permiso', () => {
    state.permissions = ['logs.index'];
    renderPage();

    expect(screen.getByText('sin permiso')).toBeTruthy();
    expect(fetchDeployments).not.toHaveBeenCalled();
  });

  it('dice que todo va bien y agrupa por tipo', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([
      deploymentService(),
      deploymentService({ service: 'odoo', name: 'Odoo', kind: 'odoo' }),
    ]);
    renderPage();

    expect(await screen.findByText(/Todo en orden/)).toBeTruthy();
    expect(screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent)).toEqual([
      'Aplicaciones',
      'Odoo',
    ]);
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('avisa de lo que falla, con el enlace a su registro', async () => {
    const service = deploymentService();
    service.environments.dev = deploymentEnvironment({
      status: 'failed',
      deploy_status: 'failed',
      deploy_url: 'https://github.com/Maya-AQSS/IaC/actions/runs/9',
    });
    vi.mocked(fetchDeployments).mockResolvedValue([service]);
    renderPage();

    expect((await screen.findByRole('alert')).textContent).toContain('maya-audit');
    const card = within(screen.getByTestId('deployment-maya-audit'));
    expect(card.getByRole('link', { name: /Ver registro.*Desarrollo/ }).getAttribute('href')).toBe(
      'https://github.com/Maya-AQSS/IaC/actions/runs/9',
    );
  });

  it('pide el historial solo al abrir los detalles', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([deploymentService()]);
    vi.mocked(fetchDeploymentEvents).mockResolvedValue([
      {
        id: 1,
        environment: 'prod',
        type: 'deployed',
        from_version: '0.9.0',
        to_version: '1.0.0',
        url: null,
        message: null,
        occurred_at: '2026-11-26T20:00:00+00:00',
      },
    ]);
    renderPage();

    const button = await screen.findByRole('button', { name: /Ver detalles/ });
    expect(fetchDeploymentEvents).not.toHaveBeenCalled();

    fireEvent.click(button);

    expect(await screen.findByText('0.9.0 → 1.0.0')).toBeTruthy();
    expect(fetchDeploymentEvents).toHaveBeenCalledWith('maya-audit');
  });

  it('explica qué pasa cuando ningún agente ha informado', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([]);
    renderPage();

    expect(await screen.findByText('Aún no hay datos')).toBeTruthy();
  });

  it('enseña el error si no se puede cargar', async () => {
    vi.mocked(fetchDeployments).mockRejectedValue(new Error('HTTP 500'));
    renderPage();

    expect((await screen.findByRole('alert')).textContent).toContain('HTTP 500');
  });
});
