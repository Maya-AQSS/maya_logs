import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const state = vi.hoisted(() => ({ permissions: [] as string[] }));

vi.mock('../api/deployments', () => ({
  fetchDeployments: vi.fn(),
  fetchDeploymentVersions: vi.fn(),
  fetchDeploymentEvents: vi.fn(),
  fetchDeploymentRequests: vi.fn(),
  fetchDeploymentRequest: vi.fn(),
  requestDeployment: vi.fn(),
  cancelDeploymentRequest: vi.fn(),
}));
vi.mock('../features/user-profile', () => ({
  useUserProfile: () => ({ hasPermission: (slug: string) => state.permissions.includes(slug) }),
}));
vi.mock('../components/layout/PermissionGate', () => ({
  PermissionGate: ({ permission, children }: { permission: string; children: React.ReactNode }) =>
    state.permissions.includes(permission) ? children : <p>sin permiso</p>,
}));

import {
  cancelDeploymentRequest,
  fetchDeploymentEvents,
  fetchDeploymentRequest,
  fetchDeploymentRequests,
  fetchDeployments,
  fetchDeploymentVersions,
  requestDeployment,
} from '../api/deployments';
import { i18n } from '../i18n';
import {
  deploymentEnvironment,
  deploymentRequest,
  deploymentService,
  deploymentStep,
  deploymentVersion,
} from '../test/deployments';
import type { DeploymentService } from '../types/deployments';
import { DeploymentsPage } from './DeploymentsPage';

const MAIN_17 = '0.0.0-main.17.g2153ae8';
const MAIN_18 = '0.0.0-main.18.g7be20f4';

const ahead = deploymentVersion(MAIN_17, {
  next_version: '1.1.0',
  commit: '2153ae8',
  title: 'feat: ver los despliegues',
  steps: { dev: deploymentStep({ current: true }) },
});
const published = deploymentVersion('1.0.0', {
  tag: 'v1.0.0',
  steps: { dev: deploymentStep({ state: 'past' }), prod: deploymentStep({ current: true }) },
});

function service(overrides: Partial<DeploymentService> = {}): DeploymentService {
  return deploymentService({
    in_sync: false,
    environments: {
      dev: deploymentEnvironment({ running_version: MAIN_17, expected_version: MAIN_17 }),
      prod: deploymentEnvironment(),
    },
    ...overrides,
  });
}

function renderPage(url = '/deployments') {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[url]}>
        <DeploymentsPage />
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('DeploymentsPage', () => {
  beforeEach(async () => {
    vi.clearAllMocks();
    await i18n.changeLanguage('es');
    state.permissions = ['deployments.index'];
    vi.mocked(fetchDeployments).mockResolvedValue([service()]);
    vi.mocked(fetchDeploymentVersions).mockResolvedValue([ahead, published]);
    vi.mocked(fetchDeploymentEvents).mockResolvedValue([]);
    vi.mocked(fetchDeploymentRequests).mockResolvedValue([]);
  });

  it('no pide nada sin el permiso', () => {
    state.permissions = ['logs.index'];
    renderPage();

    expect(screen.getByText('sin permiso')).toBeTruthy();
    expect(fetchDeployments).not.toHaveBeenCalled();
    expect(fetchDeploymentVersions).not.toHaveBeenCalled();
  });

  it('enseña lo que corre en cada entorno y las versiones con sus pasos en orden', async () => {
    renderPage();

    const row = within(await screen.findByTestId(`version-${MAIN_17}`));
    expect(row.getByText('feat: ver los despliegues')).toBeTruthy();
    expect(
      row
        .getAllByRole('button', { expanded: false })
        .map(
          (button) =>
            button.textContent?.match(/Cambio|Imagen|Registry|Desarrollo|Etiqueta|Producción/)?.[0],
        ),
    ).toEqual(['Cambio', 'Imagen', 'Registry', 'Desarrollo', 'Etiqueta', 'Producción']);
    expect(within(screen.getByTestId('environment-dev')).getByText('main.17')).toBeTruthy();
    expect(within(screen.getByTestId('environment-prod')).getByText('v1.0.0')).toBeTruthy();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  it('cambia de servicio desde la lista', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([
      service(),
      service({ service: 'odoo', name: 'Odoo', kind: 'odoo' }),
    ]);
    renderPage();

    fireEvent.click(await screen.findByRole('button', { name: /Odoo/ }));

    expect(screen.getByRole('heading', { level: 2 }).textContent).toBe('Odoo');
    await waitFor(() => expect(fetchDeploymentVersions).toHaveBeenLastCalledWith('odoo'));
  });

  it('abre el servicio del enlace', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([
      service(),
      service({ service: 'odoo', name: 'Odoo', kind: 'odoo' }),
    ]);
    renderPage('/deployments?service=odoo');

    expect((await screen.findByRole('heading', { level: 2 })).textContent).toBe('Odoo');
    expect(fetchDeploymentVersions).not.toHaveBeenCalledWith('maya-audit');
  });

  it('abre solo lo que se está construyendo, con su avance y sus pasos', async () => {
    const timing = { elapsed_seconds: 30, expected_seconds: 120, percent: null };
    vi.mocked(fetchDeployments).mockResolvedValue([
      service({ service: 'otra' }),
      service({ activity: { version: MAIN_18, step: 'image', state: 'running', ...timing } }),
    ]);
    vi.mocked(fetchDeploymentVersions).mockResolvedValue([
      deploymentVersion(MAIN_18, {
        steps: {
          image: deploymentStep({
            state: 'running',
            ...timing,
            url: 'https://github.com/Maya-AQSS/maya_audit/actions/runs/9',
            steps: [
              { name: 'Preparar', status: 'ok', seconds: 10, expected_seconds: 10 },
              { name: 'Construir', status: 'running', seconds: 20, expected_seconds: 62 },
              { name: 'Publicar', status: 'waiting', seconds: null, expected_seconds: 29 },
            ],
          }),
          registry: deploymentStep({ state: 'waiting' }),
          dev: deploymentStep({ state: 'waiting' }),
        },
      }),
      ahead,
      published,
    ]);
    renderPage();

    const details = within(await screen.findByRole('region', { name: 'Imagen · main.18' }));
    expect(details.getAllByRole('listitem')).toHaveLength(3);
    expect(details.getByText(/20 s de unos 1 min 02 s/)).toBeTruthy();
    expect(details.getByRole('link').getAttribute('href')).toMatch(/runs\/9$/);
    expect(
      within(screen.getByTestId('environment-dev'))
        .getByRole('progressbar')
        .getAttribute('aria-valuenow'),
    ).toBe('25');
  });

  it('dice qué ha fallado, por qué, y que sigue la anterior', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([
      service({
        failure: {
          version: MAIN_18,
          step: 'dev',
          state: 'failed',
          elapsed_seconds: null,
          expected_seconds: null,
          percent: null,
        },
      }),
    ]);
    vi.mocked(fetchDeploymentVersions).mockResolvedValue([
      deploymentVersion(MAIN_18, {
        steps: { dev: deploymentStep({ state: 'failed', message: 'No arrancó' }) },
      }),
      ahead,
      published,
    ]);
    renderPage();

    expect(
      (await screen.findByRole('region', { name: 'Desarrollo · main.18' })).textContent,
    ).toContain('No arrancó');
    expect(screen.getByTestId('environment-dev').textContent).toContain(
      'main.18 falló al desplegar; sigue esta',
    );
    expect(screen.getByRole('button', { name: /Reintentar en desarrollo/ })).toBeTruthy();
  });

  it('cierra y abre un paso al pulsarlo', async () => {
    renderPage();
    const row = within(await screen.findByTestId(`version-${MAIN_17}`));

    fireEvent.click(row.getByRole('button', { name: /Etiqueta/ }));
    expect(row.getByText('Sin etiqueta. Al publicarla le toca v1.1.0.')).toBeTruthy();

    fireEvent.click(row.getByRole('button', { name: /Etiqueta/ }));
    expect(row.queryByRole('region')).toBeNull();
  });

  it('explica cómo publicar y copia los comandos', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } });
    renderPage();

    fireEvent.click(await screen.findByRole('button', { name: 'Publicar main.17 como v1.1.0' }));
    const dialog = within(screen.getByRole('dialog', { name: 'Poner v1.1.0 en Producción' }));
    expect(dialog.getByText('Primero se etiqueta main.17 como v1.1.0.')).toBeTruthy();
    expect(dialog.queryByText(/base de datos/)).toBeNull();

    fireEvent.click(dialog.getByRole('button', { name: 'Copiar los comandos' }));

    expect(await dialog.findByRole('button', { name: 'Copiados' })).toBeTruthy();
    expect(writeText).toHaveBeenCalledWith('etiquetar v1.1.0 2153ae8');
    vi.unstubAllGlobals();
  });

  it('avisa de la base de datos al volver atrás', async () => {
    renderPage();

    fireEvent.click(await screen.findByRole('button', { name: 'Volver a v1.0.0' }));

    const dialog = within(screen.getByRole('dialog', { name: 'Volver a v1.0.0 en Desarrollo' }));
    expect(dialog.getByText(/base de datos no se deshace/)).toBeTruthy();
    expect(dialog.getByText('desplegar 1.0.0')).toBeTruthy();
  });

  describe('con cambios desde el panel', () => {
    beforeEach(() => {
      state.permissions = ['deployments.index', 'deployments.promote', 'deployments.rollback'];
      vi.mocked(fetchDeployments).mockResolvedValue([
        service({
          environments: {
            dev: deploymentEnvironment({ running_version: MAIN_17, changes: 'real' }),
            prod: deploymentEnvironment({ changes: 'rehearsal' }),
          },
        }),
      ]);
    });

    it('lanza la vuelta atrás en desarrollo y la sigue', async () => {
      vi.mocked(requestDeployment).mockResolvedValue(deploymentRequest());
      renderPage();

      fireEvent.click(await screen.findByRole('button', { name: 'Volver a v1.0.0' }));
      const dialog = within(screen.getByRole('dialog'));
      expect(dialog.getByText(/base de datos no se deshace/)).toBeTruthy();
      vi.mocked(fetchDeploymentRequests).mockResolvedValue([
        deploymentRequest({ action: 'rollback', message: 'Lanzando el despliegue en GitHub' }),
      ]);
      fireEvent.click(dialog.getByRole('button', { name: 'Volver a v1.0.0' }));

      const card = within(await screen.findByTestId('request'));
      expect(requestDeployment).toHaveBeenCalledWith('maya-audit', {
        environment: 'dev',
        action: 'rollback',
        version: '1.0.0',
      });
      expect(card.getByRole('status').textContent).toBe('Lanzando el despliegue en GitHub');
      expect(card.getByText(/Ana Prueba · 12 s/)).toBeTruthy();
      expect(screen.queryByRole('dialog')).toBeNull();
      // Con uno en marcha no se puede pedir otro en el mismo entorno.
      expect(
        screen.getByRole<HTMLButtonElement>('button', { name: 'Volver a v1.0.0' }).disabled,
      ).toBe(true);
    });

    it('ensaya producción sin hablar de etiquetas y enseña qué cambiaría', async () => {
      vi.mocked(requestDeployment).mockResolvedValue(deploymentRequest());
      renderPage();

      fireEvent.click(await screen.findByRole('button', { name: 'Ensayar main.17 en producción' }));
      const dialog = within(screen.getByRole('dialog', { name: 'Ensayo: main.17 en Producción' }));
      expect(dialog.getByText(/No se toca nada/)).toBeTruthy();
      expect(dialog.queryByText(/Primero se etiqueta/)).toBeNull();
      const finished = deploymentRequest({
        environment: 'prod',
        version: MAIN_17,
        rehearsal: true,
        status: 'done',
        message: 'Ensayo acabado',
        finished_at: new Date().toISOString(),
      });
      vi.mocked(fetchDeploymentRequests).mockResolvedValue([finished]);
      vi.mocked(fetchDeploymentRequest).mockResolvedValue({ ...finished, log: '+ image: main.17' });
      fireEvent.click(dialog.getByRole('button', { name: 'Ensayar' }));

      expect(await screen.findByText('+ image: main.17')).toBeTruthy();
      expect(requestDeployment).toHaveBeenCalledWith('maya-audit', {
        environment: 'prod',
        action: 'deploy',
        version: MAIN_17,
      });
    });

    it('sube a producción con la etiqueta que enseña', async () => {
      vi.mocked(fetchDeployments).mockResolvedValue([
        service({
          environments: {
            dev: deploymentEnvironment({ running_version: MAIN_17, changes: 'real' }),
            prod: deploymentEnvironment({ changes: 'real' }),
          },
        }),
      ]);
      vi.mocked(requestDeployment).mockResolvedValue(deploymentRequest());
      renderPage();

      fireEvent.click(await screen.findByRole('button', { name: 'Publicar main.17 como v1.1.0' }));
      const dialog = within(screen.getByRole('dialog', { name: 'Poner v1.1.0 en Producción' }));
      expect(dialog.getByText(/Primero se etiqueta main.17 como v1.1.0/)).toBeTruthy();
      expect(dialog.getByText(/Despliega en producción/)).toBeTruthy();
      vi.mocked(fetchDeploymentRequests).mockResolvedValue([
        deploymentRequest({ environment: 'prod', version: MAIN_17, tag: 'v1.1.0' }),
      ]);
      fireEvent.click(dialog.getByRole('button', { name: 'Poner v1.1.0' }));

      const card = within(await screen.findByTestId('request'));
      expect(card.getByText('Poner v1.1.0 en Producción')).toBeTruthy();
      expect(requestDeployment).toHaveBeenCalledWith('maya-audit', {
        environment: 'prod',
        action: 'deploy',
        version: MAIN_17,
        tag: 'v1.1.0',
      });
    });

    it('si el servidor no lo acepta, lo dice y no cierra', async () => {
      vi.mocked(requestDeployment).mockRejectedValue(new Error('Ya hay un cambio en marcha'));
      renderPage();

      fireEvent.click(await screen.findByRole('button', { name: 'Volver a v1.0.0' }));
      const dialog = within(screen.getByRole('dialog'));
      fireEvent.click(dialog.getByRole('button', { name: 'Volver a v1.0.0' }));

      expect(await dialog.findByText('Ya hay un cambio en marcha')).toBeTruthy();
    });

    it('sin el permiso solo enseña los comandos', async () => {
      state.permissions = ['deployments.index', 'deployments.promote'];
      vi.mocked(fetchDeploymentRequests).mockResolvedValue([
        deploymentRequest({ environment: 'prod', action: 'rollback' }),
      ]);
      renderPage();

      fireEvent.click(await screen.findByRole('button', { name: 'Volver a v1.0.0' }));
      const dialog = within(screen.getByRole('dialog'));

      expect(dialog.getByText(/No tienes permiso/)).toBeTruthy();
      expect(dialog.getByRole('button', { name: 'Copiar los comandos' })).toBeTruthy();
      await screen.findByTestId('request');
      expect(screen.queryByRole('button', { name: 'Anular' })).toBeNull();
    });

    it('anula un cambio en marcha', async () => {
      vi.mocked(fetchDeploymentRequests).mockResolvedValue([deploymentRequest()]);
      vi.mocked(cancelDeploymentRequest).mockResolvedValue(deploymentRequest());
      renderPage();

      const button = await screen.findByRole('button', { name: 'Anular' });
      vi.mocked(fetchDeploymentRequests).mockResolvedValue([
        deploymentRequest({ cancel_requested: true }),
      ]);
      fireEvent.click(button);

      expect(await screen.findByText('Anulando…')).toBeTruthy();
      expect(cancelDeploymentRequest).toHaveBeenCalledWith(7);
      expect(screen.queryByRole('button', { name: 'Anular' })).toBeNull();
    });
  });

  describe('Odoo', () => {
    const module = (name: string, version: string, published: boolean, isNew = false) => ({
      name,
      version,
      commit: `${name}-c`,
      published,
      new: isNew,
    });
    const image = deploymentVersion('19.0-main.19', {
      commit: 'ca7eaac6f93129913924f11058fab32ed98764b6',
      title: 'maya_core 19.0.1.2.1: optativas',
      modules: [
        module('maya_core', '19.0.1.2.1', false),
        module('maya_attendance', '19.0.1.2', true),
        module('maya_booking', '19.0.1.1.0', false, true),
      ],
      steps: { dev: deploymentStep({ current: true }) },
    });
    const before = deploymentVersion('cfb6d406', {
      commit: 'cfb6d406',
      modules: [module('maya_core', '19.0.1.1', true)],
      steps: { dev: deploymentStep({ state: 'past' }), prod: deploymentStep({ current: true }) },
    });
    const odoo = (changes: 'real' | null) =>
      service({
        service: 'odoo',
        name: 'Odoo',
        kind: 'odoo',
        environments: {
          dev: deploymentEnvironment({ running_version: '19.0-main.19', commands: null }),
          prod: deploymentEnvironment({
            running_version: 'cfb6d406',
            changes,
            commands: { tag: 'etiquetar {modulo} {tag}', deploy: 'restaurar {version}' },
          }),
        },
      });

    beforeEach(() => {
      state.permissions = ['deployments.index', 'deployments.promote', 'deployments.rollback'];
      vi.mocked(fetchDeployments).mockResolvedValue([odoo('real')]);
      vi.mocked(fetchDeploymentVersions).mockResolvedValue([image, before]);
    });

    it('enseña el recorrido entero y a qué módulos les falta la etiqueta', async () => {
      renderPage();

      const row = within(await screen.findByTestId('version-19.0-main.19'));
      for (const step of ['Cambio', 'Imagen', 'Registry', 'Desarrollo', 'Etiqueta', 'Producción']) {
        expect(row.getByRole('button', { name: new RegExp(step) })).toBeTruthy();
      }
      fireEvent.click(row.getByRole('button', { name: /Etiqueta/ }));

      expect(row.getByText('1 de 3 publicados')).toBeTruthy();
      expect(row.getByText('maya_booking 19.0.1.1.0')).toBeTruthy();
      expect(row.getAllByText('Sin publicar')).toHaveLength(2);
    });

    it('sube la imagen con las etiquetas que faltan', async () => {
      vi.mocked(requestDeployment).mockResolvedValue(deploymentRequest({ service: 'odoo' }));
      renderPage();

      const production = within(await screen.findByTestId('environment-prod'));
      fireEvent.click(await production.findByRole('button', { name: 'Publicar 19.0-main.19' }));
      const dialog = within(await screen.findByRole('dialog'));

      expect(dialog.getByText('maya_core 19.0.1.2.1')).toBeTruthy();
      expect(dialog.getByText(/maya_booking 19\.0\.1\.1\.0, que se instala/)).toBeTruthy();
      expect(dialog.queryByText(/maya_attendance/)).toBeNull();
      expect(dialog.getByText(/Primero se ensaya en una copia/)).toBeTruthy();
      fireEvent.click(dialog.getByRole('button', { name: 'Poner 19.0-main.19' }));

      await waitFor(() =>
        expect(requestDeployment).toHaveBeenCalledWith('odoo', {
          environment: 'prod',
          action: 'deploy',
          version: '19.0-main.19',
          tag: 'maya_booking v19.0.1.1.0, maya_core v19.0.1.2.1',
        }),
      );
    });

    it('en desarrollo solo da los comandos, uno por módulo', async () => {
      vi.mocked(fetchDeployments).mockResolvedValue([odoo(null)]);
      renderPage();

      const production = within(await screen.findByTestId('environment-prod'));
      fireEvent.click(await production.findByRole('button', { name: 'Publicar 19.0-main.19' }));
      const dialog = within(await screen.findByRole('dialog'));

      expect(
        dialog.getByText(
          /etiquetar maya_booking v19\.0\.1\.1\.0\s+etiquetar maya_core v19\.0\.1\.2\.1/,
        ),
      ).toBeTruthy();
      expect(dialog.queryByRole('button', { name: /^Poner/ })).toBeNull();
    });

    it('avisa de lo que se pierde al volver atrás', async () => {
      vi.mocked(fetchDeploymentVersions).mockResolvedValue([
        { ...image, steps: { ...image.steps, prod: deploymentStep({ current: true }) } },
        { ...before, steps: { ...before.steps, prod: deploymentStep({ state: 'past' }) } },
      ]);
      renderPage();

      const production = within(await screen.findByTestId('environment-prod'));
      fireEvent.click(await production.findByRole('button', { name: 'Volver a cfb6d406' }));
      const dialog = within(await screen.findByRole('dialog'));

      expect(dialog.getByText(/Se pierde todo lo que se haya escrito/)).toBeTruthy();
      expect(dialog.queryByText(/se etiquetan/)).toBeNull();
    });
  });

  it('no ofrece cambiar lo que solo se cambia desde IaC', async () => {
    const environment = deploymentEnvironment({ commands: null });
    vi.mocked(fetchDeployments).mockResolvedValue([
      service({ kind: 'odoo', environments: { dev: environment, prod: environment } }),
    ]);
    renderPage();
    await screen.findByTestId(`version-${MAIN_17}`);

    expect(screen.queryByRole('button', { name: /Volver|Publicar|Poner/ })).toBeNull();
  });

  it('avisa si un servidor deja de informar', async () => {
    vi.mocked(fetchDeployments).mockResolvedValue([
      service({
        environments: {
          dev: deploymentEnvironment({ stale: true }),
          prod: deploymentEnvironment(),
        },
      }),
    ]);
    renderPage();

    expect(await screen.findByText(/Desarrollo: el servidor ha dejado de informar/)).toBeTruthy();
  });

  it('pide el historial solo al abrir los detalles', async () => {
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
