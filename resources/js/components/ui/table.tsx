import * as React from "react"

import { cn } from "@/lib/utils"

/** Si no cabe a lo ancho, el contenedor se puede enfocar para desplazarlo con el teclado. */
function useDesborde() {
  const ref = React.useRef<HTMLDivElement>(null)
  const [desborda, setDesborda] = React.useState(false)

  React.useEffect(() => {
    const contenedor = ref.current

    if (!contenedor) {
      return
    }

    const medir = () => setDesborda(contenedor.scrollWidth > contenedor.clientWidth)
    const observador = new ResizeObserver(medir)
    observador.observe(contenedor)

    if (contenedor.firstElementChild) {
      observador.observe(contenedor.firstElementChild)
    }

    return () => observador.disconnect()
  }, [])

  return { ref, desborda }
}

function Table({ className, ...props }: React.ComponentProps<"table">) {
  const { ref, desborda } = useDesborde()

  return (
    <div
      ref={ref}
      data-slot="table-container"
      className="relative w-full overflow-x-auto rounded-[inherit] focus-visible:foco"
      {...(desborda ? { tabIndex: 0, role: "region", "aria-label": "Tabla desplazable" } : {})}
    >
      <table
        data-slot="table"
        className={cn("w-full caption-bottom text-sm", className)}
        {...props}
      />
    </div>
  )
}

function TableHeader({ className, ...props }: React.ComponentProps<"thead">) {
  return (
    <thead
      data-slot="table-header"
      className={cn("[&_tr]:border-b", className)}
      {...props}
    />
  )
}

function TableBody({ className, ...props }: React.ComponentProps<"tbody">) {
  return (
    <tbody
      data-slot="table-body"
      className={cn("[&_tr:last-child]:border-0", className)}
      {...props}
    />
  )
}

function TableFooter({ className, ...props }: React.ComponentProps<"tfoot">) {
  return (
    <tfoot
      data-slot="table-footer"
      className={cn("border-t border-border/60 [&>tr]:last:border-b-0", className)}
      {...props}
    />
  )
}

function TableRow({ className, ...props }: React.ComponentProps<"tr">) {
  return (
    <tr
      data-slot="table-row"
      className={cn("border-b border-border/70 transition-colors duration-150 hover:bg-foreground/[0.025]", className)}
      {...props}
    />
  )
}

function TableHead({ className, ...props }: React.ComponentProps<"th">) {
  return (
    <th
      data-slot="table-head"
      className={cn(
        "h-10 px-3 text-left align-middle text-[11px] font-medium tracking-[0.06em] whitespace-nowrap text-muted-foreground/80 uppercase",
        className
      )}
      {...props}
    />
  )
}

function TableCell({ className, ...props }: React.ComponentProps<"td">) {
  return (
    <td
      data-slot="table-cell"
      className={cn("px-3 py-3 align-middle", className)}
      {...props}
    />
  )
}

export { Table, TableHeader, TableBody, TableFooter, TableRow, TableHead, TableCell }
