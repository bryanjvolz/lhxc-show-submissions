describe('Show Submissions Admin Interface', () => {
  beforeEach(() => {
    cy.loginAsAdmin()
    
    // Visit the admin page
    cy.visit('/wp-admin/admin.php?page=show-submissions')
  })

  it('should display submissions list', () => {
    cy.get('.wp-list-table').should('be.visible')
    cy.get('tr[data-id]').should('have.length.at.least', 1)
  })

  it('should toggle submission approval', () => {
    // Find first unapproved submission
    cy.get('.approval-toggle:not(:checked)').first().as('toggleButton')
    
    cy.intercept('POST', '**/admin-ajax.php').as('approval')
    cy.get('@toggleButton').click()
    cy.wait('@approval').its('response.body.success').should('eq', true)
    cy.get('@toggleButton').closest('tr').invoke('attr', 'data-id').then(id => {
      cy.reload()
      cy.get(`tr[data-id="${id}"] .approval-toggle`).should('be.checked').click()
      cy.wait('@approval').its('response.body.success').should('eq', true)
      cy.reload()
      cy.get(`tr[data-id="${id}"] .approval-toggle`).should('not.be.checked')
    })
  })

  it('should view submission details', () => {
    // Click view details button
    cy.get('.button').contains('View Details').first().click()
    
    // Verify details page loaded
    cy.get('.wrap h1').should('contain', 'Submission Details')
  })
})