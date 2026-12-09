describe('Submission form regressions', () => {
  beforeEach(() => {
    cy.intercept('GET', '/form-regression-test', {
      statusCode: 200,
      headers: { 'content-type': 'text/html' },
      body: '<!doctype html><html><body></body></html>'
    })
    cy.visit('/form-regression-test')
    cy.document().then(doc => {
      doc.body.innerHTML = `
        <div id="step1">
          <form id="showSubmissionStep1">
            <input id="booking_name" name="booking_name" value="Organizer">
            <div id="booking_email_group"><input id="booking_email"></div>
            <input id="venue_name" name="venue_name" value="Venue">
            <div id="venue_address_group"><input id="venue_address_input" value="123 Main Street"></div>
            <input id="venue_address"><input id="venue_street"><input id="venue_city">
            <input id="venue_state"><input id="venue_zip">
            <input name="show_date" value="2026-12-10">
            <input name="door_time" value="18:00">
            <input name="time_zone" value="America/New_York">
            <input name="ticket_price" value="10">
            <textarea name="performers">Band</textarea>
            <div id="dropZone"><input type="file" id="images" name="images[]" multiple></div>
            <div id="imagePreview"></div>
            <button type="submit">Review</button>
          </form>
        </div>
        <div id="step2"><div id="submissionReview"></div>
          <button type="button" class="back-button">Back</button>
          <button type="button" class="submit-button">Submit Show</button>
        </div>`
    })
    cy.readFile('src/js/form.js').then(source => {
      cy.window().then(win => {
        win.showSubmissions = { ajaxurl: '/admin-ajax.php', nonce: 'test' }
        win.eval(source)
        win.document.dispatchEvent(new win.Event('DOMContentLoaded'))
      })
    })
  })

  it('shows selected flyers in review and reflects removals', () => {
    cy.get('#images').selectFile([
      'cypress/fixtures/test-flyer.jpg',
      'cypress/fixtures/test-flyer-1.jpeg'
    ], { force: true })
    cy.get('#imagePreview img').should('have.length', 2)
    cy.get('#showSubmissionStep1').submit()
    cy.get('.review-images img').should('have.length', 2).should(images => {
      images.each((index, image) => expect(image.naturalWidth).to.be.greaterThan(0))
    })
    cy.get('.back-button').click()
    cy.get('.remove-image').first().click()
    cy.get('#showSubmissionStep1').submit()
    cy.get('.review-images img').should('have.length', 1)
      .and('have.attr', 'alt', 'Flyer preview: test-flyer-1.jpeg')
  })

  it('reports an unexpected server response without a JSON parse alert', () => {
    cy.window().then(win => {
      cy.stub(win, 'fetch').resolves(new win.Response('<html>Server error</html>', {
        status: 500,
        headers: { 'content-type': 'text/html' }
      }))
      cy.stub(win, 'alert').as('alert')
    })
    cy.get('#showSubmissionStep1').submit()
    cy.get('#step2').should('have.class', 'show')
    cy.get('#step2 .submit-button').click()
    cy.get('@alert').should('have.been.calledOnce')
      .and('have.been.calledWithMatch', 'unexpected response (HTTP 500)')
    cy.get('#step2 .submit-button').should('not.be.disabled')
  })

  it('submits the selected flyer and resets after a successful response', () => {
    cy.window().then(win => {
      cy.stub(win, 'fetch').resolves(new win.Response(JSON.stringify({
        success: true,
        data: { message: 'Show submission received successfully!' }
      }), { status: 200, headers: { 'content-type': 'application/json' } })).as('fetch')
      cy.stub(win, 'alert').as('alert')
    })
    cy.get('#images').selectFile('cypress/fixtures/test-flyer.jpg', { force: true })
    cy.get('#showSubmissionStep1').submit()
    cy.get('#step2 .submit-button').click()
    cy.get('@fetch').should('have.been.calledOnce').then(fetch => {
      const body = fetch.firstCall.args[1].body
      expect(body.get('action')).to.equal('submit_show')
      expect(body.get('images[]').name).to.equal('test-flyer.jpg')
    })
    cy.get('@alert').should('have.been.calledWith', 'Show submission received successfully!')
    cy.get('#imagePreview img').should('not.exist')
    cy.get('#step2').should('not.have.class', 'show')
  })
})
