/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

export interface Reference {
  $ref: string
}

export interface Schema {
  type?: string | string[]
  format?: string
  description?: string
  default?: unknown
  example?: unknown
  enum?: unknown[]
  required?: string[]
  properties?: Record<string, Schema | Reference>
  items?: Schema | Reference
  allOf?: (Schema | Reference)[]
  oneOf?: (Schema | Reference)[]
  anyOf?: (Schema | Reference)[]
  readOnly?: boolean
}

export interface Parameter {
  name: string
  in: 'path' | 'query' | 'header' | 'cookie'
  required?: boolean
  description?: string
  schema?: Schema | Reference
}

export interface MediaType {
  schema?: Schema | Reference
}

export interface RequestBody {
  description?: string
  required?: boolean
  content: Record<string, MediaType>
}

export interface Response {
  description?: string
  content?: Record<string, MediaType>
}

export interface Operation {
  operationId?: string
  tags?: string[]
  summary?: string
  description?: string
  parameters?: (Parameter | Reference)[]
  requestBody?: RequestBody | Reference
  responses?: Record<string, Response | Reference>
  deprecated?: boolean
}

export const HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'] as const
export type HttpMethod = (typeof HTTP_METHODS)[number]

export type PathItem = Partial<Record<HttpMethod, Operation>> & {
  parameters?: (Parameter | Reference)[]
}

export interface OpenApiDocument {
  openapi: string
  info: { title: string; version: string; description?: string }
  paths: Record<string, PathItem>
  components?: {
    schemas?: Record<string, Schema>
    parameters?: Record<string, Parameter>
    requestBodies?: Record<string, RequestBody>
    responses?: Record<string, Response>
  }
}

export interface ApiOperation {
  id: string
  method: HttpMethod
  path: string
  tag: string
  operation: Operation
  parameters: Parameter[]
  requestBody: RequestBody | null
}

export function isReference(value: unknown): value is Reference {
  return typeof value === 'object' && value !== null && '$ref' in value
}

export function resolve<T>(document: OpenApiDocument, value: T | Reference): T | null {
  let current: unknown = value
  // a reference can point to another one; the limit stops a reference loop
  for (let depth = 0; isReference(current) && depth < 10; depth++) {
    current = followReference(document, current.$ref)
  }

  return isReference(current) || current === undefined ? null : (current as T)
}

function followReference(document: OpenApiDocument, ref: string): unknown {
  if (!ref.startsWith('#/')) {
    return undefined
  }

  let node: unknown = document
  for (const rawPart of ref.slice(2).split('/')) {
    const part = rawPart.replace(/~1/g, '/').replace(/~0/g, '~')
    if (typeof node !== 'object' || node === null || !(part in node)) {
      return undefined
    }
    node = (node as Record<string, unknown>)[part]
  }

  return node
}

export function listOperations(document: OpenApiDocument): ApiOperation[] {
  const operations: ApiOperation[] = []
  for (const [path, pathItem] of Object.entries(document.paths)) {
    for (const method of HTTP_METHODS) {
      const operation = pathItem[method]
      if (operation === undefined) {
        continue
      }

      // parameters of an operation override those of its path with the same name and location
      const parameters = new Map<string, Parameter>()
      for (const candidate of [...(pathItem.parameters ?? []), ...(operation.parameters ?? [])]) {
        const parameter = resolve(document, candidate)
        if (parameter !== null) {
          parameters.set(`${parameter.in}:${parameter.name}`, parameter)
        }
      }

      operations.push({
        id: operation.operationId ?? `${method}-${path}`,
        method,
        path,
        tag: operation.tags?.[0] ?? '',
        operation,
        parameters: [...parameters.values()],
        requestBody: operation.requestBody === undefined ? null : resolve(document, operation.requestBody),
      })
    }
  }

  return operations.sort((a, b) => a.tag.localeCompare(b.tag) || a.path.localeCompare(b.path) || HTTP_METHODS.indexOf(a.method) - HTTP_METHODS.indexOf(b.method))
}

export function describeType(document: OpenApiDocument, schema: Schema | Reference | undefined): string {
  if (schema === undefined) {
    return ''
  }

  if (isReference(schema)) {
    return schema.$ref.split('/').pop() ?? ''
  }

  const types = Array.isArray(schema.type) ? schema.type : schema.type === undefined ? [] : [schema.type]
  const described = types.map((type) => (type === 'array' ? `${describeType(document, schema.items)}[]` : type))
  if (schema.format !== undefined) {
    described.push(`(${schema.format})`)
  }

  return described.join(' ')
}

export function exampleOf(document: OpenApiDocument, schema: Schema | Reference | undefined, depth = 0): unknown {
  const resolved = schema === undefined ? null : resolve(document, schema)
  // nested resources would give an endless example: below this depth they are left out
  if (resolved === null || depth > 4) {
    return null
  }

  if (resolved.example !== undefined) {
    return resolved.example
  }

  if (resolved.default !== undefined && resolved.default !== '') {
    return resolved.default
  }

  if (resolved.enum !== undefined && resolved.enum.length > 0) {
    return resolved.enum[0]
  }

  const parts = resolved.allOf ?? (resolved.oneOf ?? resolved.anyOf)?.slice(0, 1)
  if (parts !== undefined) {
    return parts.reduce<Record<string, unknown>>((merged, part) => {
      const example = exampleOf(document, part, depth + 1)
      return typeof example === 'object' && example !== null && !Array.isArray(example) ? { ...merged, ...example } : merged
    }, {})
  }

  if (Array.isArray(resolved.type) && resolved.type.includes('null')) {
    return null
  }

  const type = resolved.type
  switch (type) {
    case 'object': {
      const example: Record<string, unknown> = {}
      for (const [name, property] of Object.entries(resolved.properties ?? {})) {
        const resolvedProperty = resolve(document, property)
        if (resolvedProperty?.readOnly !== true) {
          example[name] = exampleOf(document, property, depth + 1)
        }
      }
      return example
    }
    case 'array':
      return [exampleOf(document, resolved.items, depth + 1)]
    case 'integer':
    case 'number':
      return 0
    case 'boolean':
      return false
    case 'string':
      return resolved.format === 'date-time' ? new Date().toISOString() : ''
    default:
      return resolved.properties === undefined ? null : exampleOf(document, { ...resolved, type: 'object' }, depth)
  }
}
