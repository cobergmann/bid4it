PORT ?= 8080
URL = http://localhost:$(PORT)

.PHONY: dev
dev:
	@echo ""
	@echo "bid4it ready at $(URL)"
	@echo "press ctrl-c to stop"
	@echo ""
	@sleep 0.5 && open $(URL)
	@php -S localhost:$(PORT)
