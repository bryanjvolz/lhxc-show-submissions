describe('Bulk submission status controls', () => {
  beforeEach(() => {
    cy.intercept('GET', '/admin-bulk-test', {
      statusCode: 200,
      headers: { 'content-type': 'text/html' },
      body: '<!doctype html><html><body></body></html>'
    })
    cy.visit('/admin-bulk-test')
    cy.document().then(doc => {
      doc.body.innerHTML = `
        <select id="submission-status-filter">
          <option value="New" selected>New</option><option value="Edited">Edited</option>
        </select>
        <div id="bulk-status-message"></div>
        <form id="bulk-status-form" data-status-filter="New">
          <select id="bulk-submission-status" required>
            <option value="">Select</option><option value="Edited">Edited</option><option value="Approved">Approved</option>
          </select>
          <button type="submit">Apply</button>
          <table><thead><tr><th><input type="checkbox" id="select-all-submissions"></th></tr></thead>
            <tbody>
              <tr data-id="1"><td><input class="submission-select" type="checkbox" value="1"></td>
                <td class="submission-status">New</td><td><input type="checkbox" class="approval-toggle"></td></tr>
              <tr data-id="2"><td><input class="submission-select" type="checkbox" value="2"></td>
                <td class="submission-status">New</td><td><input type="checkbox" class="approval-toggle"></td></tr>
            </tbody></table>
        </form>`
    })
    cy.readFile('dist/js/admin.min.js').then(source => {
      cy.window().then(win => {
        const jquery = (selector, context) => {
          if (selector === win.document) return { ready: callback => callback(jquery) }
          return Cypress.$(selector, context || win.document)
        }
        jquery.ajax = () => { throw new Error('Unexpected request') }
        win.jQuery = jquery
        win.showSubmissionsAdmin = { ajaxurl: '/wp-admin/admin-ajax.php', nonce: 'test' }
        win.eval(source)
      })
    })
  })

  it('updates selected rows and reports partial failures using the applied filter', () => {
    cy.window().then(win => {
      cy.stub(win.jQuery, 'ajax').callsFake(options => {
        expect(options.data).to.deep.equal({
          action: 'bulk_update_submission_status', nonce: 'test', ids: ['1', '2'], status: 'Edited'
        })
        options.success({
          success: true,
          data: { status: 'Edited', updated: [{ id: 1, warning: '' }], failed: [{ id: 2, message: 'Save failed.' }] }
        })
        options.complete()
      }).as('request')
    })
    cy.get('#select-all-submissions').check()
    cy.get('.submission-select:checked').should('have.length', 2)
    cy.get('#submission-status-filter').select('Edited')
    cy.get('#bulk-submission-status').select('Edited')
    cy.get('#bulk-status-form').submit()
    cy.get('@request').should('have.been.calledOnce')
    cy.get('tr[data-id="1"]').should('not.exist')
    cy.get('tr[data-id="2"] .submission-select').should('be.checked')
    cy.get('#bulk-status-message').should('contain', 'Updated 1 submission(s).').and('contain', 'Submission #2: Save failed.')
    cy.get('#select-all-submissions').should('be.checked').and('not.be.disabled')
  })

  it('keeps selection and reports an unknown outcome on transport failure', () => {
    cy.window().then(win => {
      cy.stub(win.jQuery, 'ajax').callsFake(options => {
        options.error()
        options.complete()
      })
    })
    cy.get('.submission-select').first().check()
    cy.get('#select-all-submissions').should('have.prop', 'indeterminate', true)
    cy.get('#bulk-submission-status').select('Approved')
    cy.get('#bulk-status-form').submit()
    cy.get('#bulk-status-message').should('contain', 'Reload the list')
    cy.get('.submission-select').first().should('be.checked').and('not.be.disabled')
  })

  it('updates approval and clears selection when the list is unfiltered', () => {
    cy.get('#bulk-status-form').invoke('attr', 'data-status-filter', '')
    cy.window().then(win => {
      cy.stub(win.jQuery, 'ajax').callsFake(options => {
        options.success({
          success: true,
          data: { status: 'Approved', updated: [{ id: 1, warning: 'Notification failed.' }], failed: [] }
        })
        options.complete()
      })
    })
    cy.get('.submission-select').first().check()
    cy.get('#bulk-submission-status').select('Approved')
    cy.get('#bulk-status-form').submit()
    cy.get('tr[data-id="1"] .submission-status').should('have.text', 'Approved')
    cy.get('tr[data-id="1"] .approval-toggle').should('be.checked')
    cy.get('tr[data-id="1"] .submission-select').should('not.be.checked')
    cy.get('#bulk-status-message').should('have.class', 'notice-warning').and('contain', 'Notification failed.')
  })
})
