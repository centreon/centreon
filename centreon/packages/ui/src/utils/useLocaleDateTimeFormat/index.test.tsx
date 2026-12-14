import dayjs from "dayjs";
import { useEffect } from "react";
import "dayjs/locale/en";

import { ListingVariant, ThemeMode, userAtom } from "@centreon/ui-context";
import { type RenderResult, render } from "@testing-library/react";
import localizedFormatPlugin from "dayjs/plugin/localizedFormat";
import timezonePlugin from "dayjs/plugin/timezone";
import utcPlugin from "dayjs/plugin/utc";
import { Provider, useSetAtom } from "jotai";

import { type LocaleDateTimeFormat, useLocaleDateTimeFormat } from ".";

dayjs.extend(timezonePlugin);
dayjs.extend(utcPlugin);
dayjs.extend(localizedFormatPlugin);

let context: LocaleDateTimeFormat;

const TestComponent = ({ locale }: { locale: string }): JSX.Element => {
	const localeDateTimeFormat = useLocaleDateTimeFormat();
	const setUser = useSetAtom(userAtom);

	useEffect(() => {
		setUser({
			alias: "admin",
			canManageApiTokens: false,
			default_page: "/monitoring/resources",
			isExportButtonEnabled: false,
			locale,
			name: "admin",
			themeMode: ThemeMode.light,
			timezone: "Europe/Paris",
			use_deprecated_pages: false,
			user_interface_density: ListingVariant.compact,
		});
	}, [setUser, locale]);

	context = localeDateTimeFormat;

	return <div />;
};

const renderLocaleDateTimeFormat = (locale = "en"): RenderResult => {
	return render(
		<Provider>
			<TestComponent locale={locale} />
		</Provider>,
	);
};

const dateTime = "1995-12-17T03:24:00Z";

describe(useLocaleDateTimeFormat, () => {
	describe("toDateTime", () => {
		it("formats the given Date to a string showing the date and the time", () => {
			renderLocaleDateTimeFormat();

			const formattedDateTime = context.toDateTime(new Date(dateTime));

			expect(formattedDateTime).toEqual("12/17/1995 4:24 AM");
		});
	});

	describe("toDate", () => {
		it("formats the given Date to a string showing the date", () => {
			renderLocaleDateTimeFormat();

			const formattedDateTime = context.toDate(new Date(dateTime));

			expect(formattedDateTime).toEqual("12/17/1995");
		});
	});

	describe("toTime", () => {
		it("formats the given Date to a string showing the time", () => {
			renderLocaleDateTimeFormat();

			const formattedDateTime = context.toTime(new Date(dateTime));

			expect(formattedDateTime).toEqual("4:24 AM");
		});
	});

	describe("toIsoString", () => {
		it("formats the given Date to an ISO complient string", () => {
			renderLocaleDateTimeFormat();

			const formattedDateTime = context.toIsoString(new Date(dateTime));

			expect(formattedDateTime).toEqual("1995-12-17T03:24:00Z");
		});
	});

	describe("toHumanizedDuration", () => {
		it("formats the given duration to a humanized duration", () => {
			renderLocaleDateTimeFormat();

			const formattedDateTime = context.toHumanizedDuration(22141);

			expect(formattedDateTime).toEqual("6h 9m 1s");
		});

		it("keeps only the given number of largest units, rounded", () => {
			renderLocaleDateTimeFormat();

			expect(context.toHumanizedDuration(22141, 1)).toEqual("6h");
			expect(context.toHumanizedDuration(22141, 2)).toEqual("6h 9m");
			expect(context.toHumanizedDuration(135, 1)).toEqual("2m");
			expect(context.toHumanizedDuration(15, 1)).toEqual("15s");
		});

		it("uses the short units of the user locale", () => {
			renderLocaleDateTimeFormat("fr_FR");

			expect(context.toHumanizedDuration(2 * 86400, 1)).toEqual("2j");
		});
	});
});
