/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import '../scss/api.scss'
import {
  type ApiOperation,
  type OpenApiDocument,
  type RequestBody,
  MissingParameterError,
  buildRequestUrl,
  describeType,
  exampleOf,
  listOperations,
  resolve,
} from './api-explorer/openapi'

type Labels = Record<
  | 'parameters'
  | 'noParameters'
  | 'name'
  | 'location'
  | 'type'
  | 'description'
  | 'value'
  | 'required'
  | 'requestBody'
  | 'contentType'
  | 'responseFormat'
  | 'send'
  | 'responses'
  | 'code'
  | 'result'
  | 'deprecated'
  | 'admin'
  | 'missingParameter'
  | 'invalidJson'
  | 'loadError',
  string
>

const RESPONSE_FORMATS = ['application/json', 'application/ld+json']

function element<K extends keyof HTMLElementTagNameMap>(
  tag: K,
  attributes: Record<string, string> = {},
  ...children: (Node | string)[]
): HTMLElementTagNameMap[K] {
  const created = document.createElement(tag)
  for (const [name, value] of Object.entries(attributes)) {
    created.setAttribute(name, value)
  }
  created.append(...children)

  return created
}

function methodBadge(method: string): HTMLElement {
  return element('span', { class: `badge api-method api-method-${method}` }, method.toUpperCase())
}

function adminBadge(label: string): HTMLElement {
  return element('span', { class: 'badge text-bg-danger api-admin' }, label)
}

function sortedContentTypes(requestBody: RequestBody, method: string): string[] {
  const preferred = method === 'patch' ? 'application/merge-patch+json' : 'application/json'

  return Object.keys(requestBody.content).sort((a, b) => Number(b === preferred) - Number(a === preferred))
}

class ApiExplorer {
  private operations: ApiOperation[] = []

  constructor(
    private readonly root: HTMLElement,
    private readonly labels: Labels,
    private readonly apiDocument: OpenApiDocument
  ) {}

  start(): void {
    this.operations = listOperations(this.apiDocument)
    this.renderNavigation()

    const filter = this.root.querySelector<HTMLInputElement>('#api-filter')
    filter?.addEventListener('input', () => this.filterNavigation(filter.value))

    window.addEventListener('hashchange', () => this.showOperationFromHash())
    this.showOperationFromHash()
  }

  private renderNavigation(): void {
    const navigation = this.root.querySelector<HTMLElement>('#api-operations')
    if (navigation === null) {
      return
    }

    const byGroup = Map.groupBy(this.operations, (operation) => `${operation.group}${operation.admin ? ' admin' : ''}`)
    for (const [key, operations] of byGroup) {
      const first = operations[0]
      if (first === undefined) {
        continue
      }
      const group = element('div', { class: 'list-group list-group-flush mb-3', 'data-tag': key })
      for (const operation of operations) {
        group.append(
          element(
            'a',
            {
              href: `#${encodeURIComponent(operation.id)}`,
              class: 'list-group-item list-group-item-action api-operation-link',
              'data-operation': operation.id,
              'data-search': `${key} ${operation.method} ${operation.path} ${operation.operation.summary ?? ''}`.toLowerCase(),
            },
            methodBadge(operation.method),
            ' ',
            element('code', {}, operation.path)
          )
        )
      }
      const title = element('h6', { class: 'api-tag', 'data-tag': key }, first.group)
      if (first.admin) {
        title.append(' ', adminBadge(this.labels.admin))
      }
      navigation.append(title, group)
    }
  }

  private filterNavigation(search: string): void {
    const words = search.toLowerCase().split(/\s+/).filter((word) => word !== '')
    for (const link of this.root.querySelectorAll<HTMLElement>('.api-operation-link')) {
      const text = link.dataset.search ?? ''
      link.hidden = !words.every((word) => text.includes(word))
    }

    for (const group of this.root.querySelectorAll<HTMLElement>('.list-group[data-tag]')) {
      const empty = group.querySelector('.api-operation-link:not([hidden])') === null
      group.hidden = empty
      const title = group.previousElementSibling
      if (title instanceof HTMLElement) {
        title.hidden = empty
      }
    }
  }

  private showOperationFromHash(): void {
    const id = decodeURIComponent(window.location.hash.slice(1))
    const operation = this.operations.find((candidate) => candidate.id === id)

    for (const link of this.root.querySelectorAll<HTMLElement>('.api-operation-link')) {
      link.classList.toggle('active', link.dataset.operation === id)
    }

    const intro = this.root.querySelector<HTMLElement>('#api-intro')
    const panel = this.root.querySelector<HTMLElement>('#api-operation')
    if (intro === null || panel === null) {
      return
    }

    intro.hidden = operation !== undefined
    panel.hidden = operation === undefined
    panel.replaceChildren()
    if (operation !== undefined) {
      panel.append(...this.renderOperation(operation))
    }
  }

  private renderOperation(apiOperation: ApiOperation): Node[] {
    const { method, path, operation } = apiOperation
    const nodes: Node[] = []

    const title = element('h3', { class: 'api-operation-title' }, methodBadge(method), ' ', element('code', {}, path))
    if (apiOperation.admin) {
      title.append(' ', adminBadge(this.labels.admin))
    }
    if (operation.deprecated === true) {
      title.append(' ', element('span', { class: 'badge text-bg-warning' }, this.labels.deprecated))
    }
    nodes.push(title)

    if (operation.summary !== undefined) {
      nodes.push(element('p', { class: 'lead' }, operation.summary))
    }
    if (operation.description !== undefined && operation.description !== operation.summary) {
      nodes.push(element('p', {}, operation.description))
    }

    const form = element('form', { class: 'api-try', novalidate: '' })
    form.append(this.renderParameters(apiOperation))

    const bodyField = apiOperation.requestBody === null ? null : this.renderRequestBody(form, apiOperation.requestBody, method)

    const responseFormat = element('select', { class: 'form-select', name: 'accept', id: 'api-accept' })
    responseFormat.append(...RESPONSE_FORMATS.map((format) => element('option', { value: format }, format)))
    form.append(
      element(
        'div',
        { class: 'row g-2 align-items-end mb-3' },
        element('div', { class: 'col-auto' }, element('label', { class: 'form-label', for: 'api-accept' }, this.labels.responseFormat), responseFormat),
        element('div', { class: 'col-auto' }, element('button', { type: 'submit', class: 'btn btn-primary' }, this.labels.send))
      )
    )

    const result = element('section', { class: 'api-result', hidden: '' })
    form.addEventListener('submit', (event) => {
      event.preventDefault()
      void this.send(apiOperation, form, bodyField, result)
    })

    nodes.push(form, result, this.renderResponses(apiOperation))

    return nodes
  }

  private renderParameters(apiOperation: ApiOperation): Node {
    const section = element('section', { class: 'mb-3' }, element('h4', {}, this.labels.parameters))
    if (apiOperation.parameters.length === 0) {
      section.append(element('p', { class: 'text-body-secondary' }, this.labels.noParameters))
      return section
    }

    const body = element('tbody')
    for (const parameter of apiOperation.parameters) {
      const name = element('td', {}, element('code', {}, parameter.name))
      if (parameter.required === true) {
        name.append(' ', element('span', { class: 'text-danger', title: this.labels.required }, '*'))
      }

      const input = element('input', {
        type: 'text',
        class: 'form-control form-control-sm',
        name: `${parameter.in}:${parameter.name}`,
        'aria-label': parameter.name,
      })
      const example = exampleOf(this.apiDocument, parameter.schema)
      if (parameter.in === 'path' && example !== null && example !== '' && example !== 0) {
        input.value = String(example)
      }

      body.append(
        element(
          'tr',
          {},
          name,
          element('td', {}, parameter.in),
          element('td', {}, describeType(this.apiDocument, parameter.schema)),
          element('td', {}, parameter.description ?? ''),
          element('td', {}, input)
        )
      )
    }

    const header = element('tr', {}, ...[this.labels.name, this.labels.location, this.labels.type, this.labels.description, this.labels.value].map((label) => element('th', {}, label)))
    section.append(
      element(
        'div',
        { class: 'table-responsive' },
        element('table', { class: 'table table-sm table-striped align-middle' }, element('thead', { class: 'table-light' }, header), body)
      )
    )

    return section
  }

  private renderRequestBody(form: HTMLFormElement, requestBody: RequestBody, method: string): HTMLTextAreaElement {
    const contentTypes = sortedContentTypes(requestBody, method)
    const contentType = element('select', { class: 'form-select form-select-sm w-auto', name: 'content-type', id: 'api-content-type' })
    contentType.append(...contentTypes.map((type) => element('option', { value: type }, type)))

    const textarea = element('textarea', { class: 'form-control font-monospace', rows: '10', name: 'body', 'aria-label': this.labels.requestBody })
    const fillExample = (): void => {
      const schema = requestBody.content[contentType.value]?.schema
      textarea.value = JSON.stringify(exampleOf(this.apiDocument, schema), null, 2)
    }
    contentType.addEventListener('change', fillExample)
    fillExample()

    form.append(
      element(
        'section',
        { class: 'mb-3' },
        element('h4', {}, this.labels.requestBody),
        element(
          'div',
          { class: 'd-flex align-items-center gap-2 mb-2' },
          element('label', { for: 'api-content-type' }, this.labels.contentType),
          contentType
        ),
        textarea
      )
    )

    return textarea
  }

  private renderResponses(apiOperation: ApiOperation): Node {
    const body = element('tbody')
    for (const [code, response] of Object.entries(apiOperation.operation.responses ?? {})) {
      const resolved = resolve(this.apiDocument, response)
      body.append(element('tr', {}, element('td', {}, element('code', {}, code)), element('td', {}, resolved?.description ?? '')))
    }

    return element(
      'section',
      { class: 'mt-4' },
      element('h4', {}, this.labels.responses),
      element(
        'table',
        { class: 'table table-sm' },
        element('thead', { class: 'table-light' }, element('tr', {}, element('th', {}, this.labels.code), element('th', {}, this.labels.description))),
        body
      )
    )
  }

  private async send(apiOperation: ApiOperation, form: HTMLFormElement, bodyField: HTMLTextAreaElement | null, result: HTMLElement): Promise<void> {
    const data = new FormData(form)
    const values: Record<string, string> = {}
    for (const [name, value] of data.entries()) {
      values[name] = String(value)
    }

    let url: string
    try {
      url = buildRequestUrl(this.apiDocument, apiOperation, values)
    } catch (error) {
      if (error instanceof MissingParameterError) {
        this.showResult(result, null, this.labels.missingParameter.replace('{name}', error.parameter))
        return
      }
      throw error
    }

    const headers: Record<string, string> = { Accept: String(data.get('accept') ?? RESPONSE_FORMATS[0]) }
    let body: string | undefined
    if (bodyField !== null) {
      try {
        body = JSON.stringify(JSON.parse(bodyField.value))
      } catch {
        this.showResult(result, null, this.labels.invalidJson)
        return
      }
      headers['Content-Type'] = String(data.get('content-type') ?? 'application/json')
    }

    const request = `${apiOperation.method.toUpperCase()} ${url}`
    try {
      // the session cookie of the admin authenticates the request
      const response = await fetch(url, { method: apiOperation.method.toUpperCase(), headers, body, credentials: 'same-origin' })
      const text = await response.text()
      let shown = text
      try {
        shown = JSON.stringify(JSON.parse(text), null, 2)
      } catch {
        // not JSON: shown as it is
      }
      this.showResult(result, request, shown, `${response.status} ${response.statusText}`, response.ok)
    } catch (error) {
      this.showResult(result, request, error instanceof Error ? error.message : String(error), undefined, false)
    }
  }

  private showResult(result: HTMLElement, request: string | null, content: string, status?: string, ok = false): void {
    result.hidden = false
    result.replaceChildren(element('h4', {}, this.labels.result))
    if (request !== null) {
      result.append(element('pre', { class: 'api-request' }, request))
    }
    if (status !== undefined) {
      result.append(element('p', {}, element('span', { class: `badge ${ok ? 'text-bg-success' : 'text-bg-danger'}` }, status)))
    }
    result.append(element('pre', { class: request === null ? 'alert alert-warning' : 'api-response' }, content))
  }
}

async function main(): Promise<void> {
  const root = document.getElementById('api-explorer')
  if (root === null) {
    return
  }

  const labels = JSON.parse(root.dataset.labels ?? '{}') as Labels
  const error = root.querySelector<HTMLElement>('#api-error')
  try {
    const response = await fetch(root.dataset.openapiUrl ?? '', {
      headers: { Accept: 'application/vnd.openapi+json' },
      credentials: 'same-origin',
    })
    if (!response.ok) {
      throw new Error(`${response.status} ${response.statusText}`)
    }
    new ApiExplorer(root, labels, (await response.json()) as OpenApiDocument).start()
  } catch (exception) {
    if (error !== null) {
      error.textContent = `${labels.loadError} ${exception instanceof Error ? exception.message : ''}`
      error.hidden = false
    }
  }
}

void main()
